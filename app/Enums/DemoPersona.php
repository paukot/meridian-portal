<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The only accounts one-click demo login may sign in to. BasePortalSeeder creates them.
 */
enum DemoPersona: string
{
    case BuyerA = 'buyer_a';
    case BuyerB = 'buyer_b';
    case VendorManager = 'vendor_manager';
    case FinanceAdmin = 'finance_admin';

    public static function ownsEmail(string $email): bool
    {
        return array_any(self::cases(), fn (self $persona): bool => $persona->email() === $email);
    }

    public function email(): string
    {
        return match ($this) {
            self::BuyerA => 'buyer-a@acme.test',
            self::BuyerB => 'buyer-b@globex.test',
            self::VendorManager => 'manager@apex-supply.test',
            self::FinanceAdmin => 'finance@meridian.test',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::BuyerA => 'Buyer A — Acme',
            self::BuyerB => 'Buyer B — Globex',
            self::VendorManager => 'Vendor Manager — Apex Supply',
            self::FinanceAdmin => 'Finance Admin — Meridian',
        };
    }

    public function role(): UserRole
    {
        return match ($this) {
            self::BuyerA, self::BuyerB => UserRole::Buyer,
            self::VendorManager => UserRole::VendorManager,
            self::FinanceAdmin => UserRole::FinanceAdmin,
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::BuyerA => 'Buys for Acme Industrial within a credit limit',
            self::BuyerB => 'Buys for Globex, a separate company',
            self::VendorManager => 'Runs the Apex Supply catalog and orders',
            self::FinanceAdmin => 'Oversees every vendor, company and user',
        };
    }
}
