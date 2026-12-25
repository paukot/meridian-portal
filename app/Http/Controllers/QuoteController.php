<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Quotes\CreateDraftQuoteAction;
use App\Actions\Quotes\DeleteDraftQuoteAction;
use App\Actions\Quotes\UpdateDraftQuoteAction;
use App\Enums\QuoteStatus;
use App\Http\Requests\Quotes\IndexQuotesRequest;
use App\Http\Requests\Quotes\SaveQuoteRequest;
use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BuyerCatalog;
use App\Services\CreditExposureCalculator;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuoteController extends Controller
{
    public function index(IndexQuotesRequest $request, #[CurrentUser] User $user): Response
    {
        $status = $request->enum('status', QuoteStatus::class);
        $vendorId = $request->filled('vendor_id') ? $request->integer('vendor_id') : null;
        $search = $request->string('search')->trim()->toString();

        return Inertia::render('Quotes/Index', [
            'quotes' => fn () => Quote::query()
                ->visibleTo($user)
                ->with(['company', 'vendor'])
                ->when($status, fn (Builder $query, QuoteStatus $status) => $query->where('status', $status))
                ->when($vendorId, fn (Builder $query, int $vendorId) => $query->forVendor($vendorId))
                ->when($search !== '', fn (Builder $query) => $query->search($search))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Quote $quote): array => [
                    ...$quote->only(['id', 'number', 'status', 'currency', 'total_cents', 'notes']),
                    'company' => $quote->company->only(['id', 'name']),
                    'vendor' => $quote->vendor->only(['id', 'name']),
                    'created_at' => $quote->created_at?->toIso8601String(),
                ]),
            'vendors' => fn () => $user->vendor_id === null
                ? Vendor::query()
                    ->whereIn('id', Quote::query()->visibleTo($user)->select('vendor_id'))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : null,
            'filters' => ['status' => $status?->value, 'vendor_id' => $vendorId, 'search' => $search],
        ]);
    }

    public function create(Request $request, #[CurrentUser] User $user, BuyerCatalog $catalog): Response
    {
        Gate::authorize('create', Quote::class);

        $company = $this->company($user);
        $vendors = $catalog->vendors($company);
        $vendor = $vendors->firstWhere('id', $request->integer('vendor_id'));

        return Inertia::render('Quotes/Create', [
            'vendors' => $vendors->map(fn (Vendor $vendor): array => $vendor->only(['id', 'name'])),
            'vendor' => $vendor === null ? null : $this->vendorTerms($vendor),
            'products' => fn () => $vendor === null ? [] : $catalog->products($company, $vendor),
        ]);
    }

    public function store(SaveQuoteRequest $request, #[CurrentUser] User $user, CreateDraftQuoteAction $action): RedirectResponse
    {
        $quote = $action->execute($user, $this->company($user), $request->vendor(), $request->toData());

        return redirect()->route('quotes.show', $quote)->with('success', "Draft {$quote->number} created.");
    }

    public function show(Quote $quote, #[CurrentUser] User $user, CreditExposureCalculator $creditExposure): Response
    {
        Gate::authorize('view', $quote);

        $loaded = fn (): Quote => $quote->loadMissing(['items', 'company', 'vendor', 'creator', 'reviewer', 'order']);
        $isDraft = $quote->status === QuoteStatus::Draft;

        return Inertia::render('Quotes/Show', [
            'quote' => fn (): array => [
                ...$loaded()->only([
                    'id', 'number', 'status', 'currency', 'tax_rate_bps', 'subtotal_cents', 'tax_cents', 'total_cents',
                    'notes', 'rejection_reason', 'auto_approved',
                ]),
                'company' => $quote->company->only(['id', 'name']),
                'vendor' => $quote->vendor->only(['id', 'name']),
                'created_by' => $quote->creator->name,
                'reviewed_by' => $quote->reviewer?->name,
                'created_at' => $quote->created_at?->toIso8601String(),
                'submitted_at' => $quote->submitted_at?->toIso8601String(),
                'reviewed_at' => $quote->reviewed_at?->toIso8601String(),
                'expires_at' => $quote->expires_at?->toIso8601String(),
                'order' => $quote->order?->only(['id', 'number']),
                'items' => $quote->items->sortBy('id')->values()->map(fn (QuoteItem $item): array => $item->only([
                    'id', 'sku_snapshot', 'name_snapshot', 'quantity', 'unit_price_cents', 'pricing_source', 'line_total_cents',
                ])),
            ],
            'credit' => fn (): ?array => $this->credit($loaded(), $creditExposure),
            'can' => fn (): array => [
                'update' => $isDraft && $user->can('update', $quote),
                'delete' => $isDraft && $user->can('delete', $quote),
                'submit' => $isDraft && $loaded()->items->isNotEmpty() && $user->can('submit', $quote),
                'approve' => $quote->status->canTransitionTo(QuoteStatus::Approved) && $user->can('approve', $quote),
                'reject' => $quote->status->canTransitionTo(QuoteStatus::Rejected) && $user->can('reject', $quote),
                'convert' => $quote->status->canTransitionTo(QuoteStatus::Converted)
                    && $quote->expires_at?->isFuture() === true
                    && $user->can('convert', $quote),
            ],
            'timeline' => fn (): array => $quote->timeline(),
        ]);
    }

    public function edit(Quote $quote, BuyerCatalog $catalog): Response|RedirectResponse
    {
        Gate::authorize('update', $quote);

        if ($quote->status !== QuoteStatus::Draft) {
            return redirect()->route('quotes.show', $quote)->with('error', 'Only draft quotes can be changed.');
        }

        return Inertia::render('Quotes/Edit', [
            'quote' => fn (): array => [
                ...$quote->only(['id', 'number', 'notes']),
                'items' => $quote->items()->orderBy('id')->get()
                    ->map(fn (QuoteItem $item): array => $item->only(['product_id', 'sku_snapshot', 'name_snapshot', 'quantity'])),
            ],
            'vendor' => fn (): array => $this->vendorTerms($quote->vendor),
            'products' => fn () => $catalog->products($quote->company, $quote->vendor),
        ]);
    }

    public function update(SaveQuoteRequest $request, Quote $quote, #[CurrentUser] User $user, UpdateDraftQuoteAction $action): RedirectResponse
    {
        $action->execute($user, $quote, $request->toData());

        return redirect()->route('quotes.show', $quote)->with('success', "Draft {$quote->number} saved.");
    }

    public function destroy(Quote $quote, #[CurrentUser] User $user, DeleteDraftQuoteAction $action): RedirectResponse
    {
        Gate::authorize('delete', $quote);

        $action->execute($user, $quote);

        return redirect()->route('quotes.index', status: 303)->with('success', "Draft {$quote->number} deleted.");
    }

    /**
     * Where the company would stand if the quote became an order. Null once it no longer can, or
     * already has and is part of the exposure.
     *
     * @return array{limit_cents: int, exposure_cents: int, available_cents: int|null, projected_cents: int, is_over_limit: bool}|null
     */
    private function credit(Quote $quote, CreditExposureCalculator $creditExposure): ?array
    {
        if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Submitted, QuoteStatus::Approved], true)) {
            return null;
        }

        $credit = $creditExposure->forCompany($quote->company);

        return [
            ...$credit->toArray(),
            'projected_cents' => $credit->exposureCents + $quote->total_cents,
            'is_over_limit' => ! $credit->allows($quote->total_cents),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vendorTerms(Vendor $vendor): array
    {
        return $vendor->only(['id', 'name', 'currency', 'default_tax_rate_bps']);
    }

    private function company(User $user): Company
    {
        return Company::query()->findOrFail($user->company_id);
    }
}
