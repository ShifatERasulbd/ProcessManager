import { useState } from 'react';
import { ArrowRight, Check, Eye, EyeOff, LockKeyhole, Mail } from 'lucide-react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';

import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAppContext } from '@/context/AppContext';
import { cn } from '@/lib/utils';

// Why Google sign-in sent the user back here (GoogleAuthController redirects to /?error=...).
const GOOGLE_ERRORS = {
    google_redirect_uri_mismatch: 'Google sign-in is not set up correctly for this address. Please sign in with your email and password.',
    google_email_not_available: 'Google did not share an email address for that account. Please try another account, or sign in with your email and password.',
};

const INPUT_CLASS =
    'h-11 rounded-xl border-slate-200 bg-white pl-10 text-[15px] text-slate-800 shadow-none placeholder:text-slate-400 ' +
    'hover:border-slate-300 focus-visible:border-blue-500 focus-visible:ring-blue-500/20';

function GoogleLogo() {
    return (
        <svg viewBox="0 0 48 48" className="size-5" aria-hidden="true">
            <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.1 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.2-.1-2.4-.4-3.5z" />
            <path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.1 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z" />
            <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z" />
            <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.2-.1-2.4-.4-3.5z" />
        </svg>
    );
}

/** The login card: Google, or email and password. Sits on AuthBackdrop. */
export function LoginForm() {
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const { setUser } = useAppContext();
    const [form, setForm] = useState({ email: '', password: '' });
    const [remember, setRemember] = useState(false);
    const [showPassword, setShowPassword] = useState(false);
    const [errorMessage, setErrorMessage] = useState(() => GOOGLE_ERRORS[searchParams.get('error')] || '');
    const [isSubmitting, setIsSubmitting] = useState(false);

    const handleGoogleLogin = () => {
        // Start OAuth flow through backend route on the current app base path.
        const oauthUrl = new URL('api/auth/google/redirect', window.location.href);
        window.location.href = oauthUrl.toString();
    };

    const handleChange = (event) => {
        const { id, value } = event.target;

        setForm((previous) => ({
            ...previous,
            [id]: value,
        }));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setErrorMessage('');
        setIsSubmitting(true);

        try {
            await fetch('/sanctum/csrf-cookie', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const response = await fetch('/api/login', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ ...form, remember }),
            });

            if (!response.ok) {
                const payload = await response.json().catch(() => null);
                setErrorMessage(payload?.message || 'Unable to login. Please check your credentials.');
                return;
            }

            const userResponse = await fetch('/api/user', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (userResponse.ok) {
                const userPayload = await userResponse.json();
                setUser(userPayload);
            }

            navigate('/dashboard');
        } catch {
            setErrorMessage('Unable to reach the server. Please try again.');
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="relative w-full max-w-[440px] rounded-3xl bg-white px-7 pt-12 pb-7 shadow-[0_24px_60px_rgba(30,58,138,0.12)] ring-1 ring-slate-900/5 sm:px-9">
            {/* The logo sits on the card's top edge. */}
            <span className="absolute -top-7 left-1/2 flex size-14 -translate-x-1/2 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-blue-600 text-white shadow-lg shadow-blue-600/40">
                <Check className="size-8" strokeWidth={3} />
            </span>

            <div className="text-center">
                <p className="text-xl font-extrabold tracking-tight text-slate-900">AVANT</p>
               
                <p className="mt-1 text-sm text-slate-500">Login to your account</p>
            </div>

            <form className="mt-6 grid gap-4" onSubmit={handleSubmit}>
                

                <div className="flex items-center gap-3 text-xs font-medium text-slate-400">
                    <div className="h-px flex-1 bg-slate-200" />
                    <span>OR</span>
                    <div className="h-px flex-1 bg-slate-200" />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="email" className="text-sm font-semibold text-slate-800">
                        Email Address
                    </Label>
                    <div className="relative">
                        <Mail className="pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-slate-500" />
                        <Input
                            id="email"
                            type="email"
                            placeholder="name@example.com"
                            autoComplete="email"
                            value={form.email}
                            onChange={handleChange}
                            className={INPUT_CLASS}
                            disabled={isSubmitting}
                            required
                        />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="password" className="text-sm font-semibold text-slate-800">
                        Password
                    </Label>
                    <div className="relative">
                        <LockKeyhole className="pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-slate-500" />
                        <Input
                            id="password"
                            type={showPassword ? 'text' : 'password'}
                            placeholder="Enter your password"
                            autoComplete="current-password"
                            value={form.password}
                            onChange={handleChange}
                            className={cn(INPUT_CLASS, 'pr-11')}
                            disabled={isSubmitting}
                            required
                        />
                        <button
                            type="button"
                            onClick={() => setShowPassword((shown) => !shown)}
                            className="absolute top-1/2 right-2 flex size-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-700 focus-visible:ring-2 focus-visible:ring-blue-500/30 focus-visible:outline-none"
                            aria-label={showPassword ? 'Hide password' : 'Show password'}
                            aria-pressed={showPassword}
                        >
                            {showPassword ? <Eye className="size-[18px]" /> : <EyeOff className="size-[18px]" />}
                        </button>
                    </div>
                </div>

                <div className="flex items-center justify-between gap-3">
                    <label htmlFor="remember" className="flex cursor-pointer items-center gap-2 text-sm text-slate-700 select-none">
                        <Checkbox
                            id="remember"
                            checked={remember}
                            onCheckedChange={(checked) => setRemember(checked === true)}
                            disabled={isSubmitting}
                            className="size-[18px] rounded-[5px] border-slate-300 bg-white data-[state=checked]:border-blue-600 data-[state=checked]:bg-blue-600 data-[state=checked]:text-white"
                        />
                        Remember me
                    </label>
                  
                </div>

                {errorMessage ? (
                    <p className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-600 ring-1 ring-red-100 ring-inset" role="alert">
                        {errorMessage}
                    </p>
                ) : null}

                <button
                    type="submit"
                    disabled={isSubmitting}
                    className="mt-1 flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-blue-600 text-[15px] font-semibold text-white shadow-[0_10px_24px_rgba(37,99,235,0.35)] transition hover:bg-blue-700 focus-visible:ring-[3px] focus-visible:ring-blue-500/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-70"
                >
                    {isSubmitting ? 'Signing in...' : (
                        <>
                            Sign In <ArrowRight className="size-[18px]" />
                        </>
                    )}
                </button>

              
            </form>
        </div>
    );
}
