/**
 * The login page's background: a soft blue gradient filling the whole window,
 * with blurred circles behind the card passed as children.
 */
export function AuthBackdrop({ children }) {
    return (
        <main className="relative flex min-h-screen items-center justify-center overflow-hidden bg-gradient-to-br from-[#f7f9fe] via-[#eef2fb] to-[#e4ebf9] px-4 py-16 text-foreground">
            {/* Large pale circle, top left. */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -top-48 -left-32 size-[520px] rounded-full bg-gradient-to-br from-[#dce6fb] to-white/0 lg:size-[720px]"
            />
            {/* Blue circle rising from the bottom left. */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -bottom-56 -left-24 size-[400px] rounded-full bg-gradient-to-tr from-blue-500/80 via-blue-400/60 to-blue-200/40 lg:size-[520px]"
            />
            {/* Pale circle on the right. */}
            <div
                aria-hidden="true"
                className="pointer-events-none absolute top-1/4 -right-48 size-[480px] rounded-full bg-gradient-to-l from-[#d6e1f9] to-white/0 lg:size-[640px]"
            />

            <div className="relative z-10 flex w-full justify-center">{children}</div>
        </main>
    );
}
