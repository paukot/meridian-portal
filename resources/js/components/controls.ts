/** Shared control styles, for native elements and Inertia links alike. */
export const inputClass =
    'w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm aria-invalid:border-rose-600 disabled:bg-slate-100 disabled:text-slate-600';

const buttonBase =
    'inline-flex cursor-pointer items-center justify-center gap-2 rounded-md px-4 py-2 text-sm font-medium whitespace-nowrap disabled:cursor-default disabled:opacity-60';

export const primaryButton = `${buttonBase} bg-blue-600 text-white hover:bg-blue-700`;
export const secondaryButton = `${buttonBase} border border-slate-300 bg-white hover:border-slate-500`;
export const dangerButton = `${buttonBase} border border-rose-300 bg-white text-rose-700 hover:border-rose-600`;
export const textLink = 'font-medium text-blue-700 hover:underline';
