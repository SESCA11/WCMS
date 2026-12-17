import { Head, useForm } from '@inertiajs/react';
import {
    AlignCenter,
    ArrowRight,
    ChartNoAxesColumnIncreasing,
    Eye,
    EyeOff,
    KeyboardOffIcon,
    KeySquare,
    LoaderCircle,
    LockKeyhole,
    LogIn,
    Mail,
    MailCheck,
    ShieldCheck,
    UserRound,
    Zap,
} from 'lucide-react';
import { type FormEvent, memo, useState } from 'react';

type LoginProps = {
    loginUrl: string;
    usernameLoginAvailable: boolean;
};

export default function Login({ loginUrl, usernameLoginAvailable }: LoginProps) {
    const [passwordVisible, setPasswordVisible] = useState(false);
    const csrfToken = typeof document !== 'undefined'
        ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        : '';
    const form = useForm({
        login: '',
        password: '',
        remember: false,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        // The authenticated application is a Blade document, while the login
        // screen is rendered by Inertia. Submit this boundary as a normal
        // browser form so the redirect replaces the login document instead of
        // trying to mount a Blade page inside the Inertia shell.
        const submitButton = event.currentTarget.querySelector<HTMLButtonElement>('button[type="submit"]');
        if (submitButton) submitButton.disabled = true;
    };

    return (
        <>
            <Head title="Login" />
            <main className="login-page">
                <div className="login-stage">
                    <div className="login-card">
                        <section
                            aria-label="Wahana Complaint Management System"
                            className="brand-panel"
                        >
                            <div className="brand-shape brand-shape-one" aria-hidden="true" />

                            <header className="brand-header">
                                <img
                                    src="/assets/wahana-logo-transparent.png"
                                    alt="Wahana Express"
                                    className="brand-logo"
                                />
                                    <span className="brand-wordmark">WCMS</span>
                            </header>

                            <div className="brand-copy">
                                    <span className="brand-eyebrow">
                                    Wahana Express
                                </span>
                                <h1>
                                    Together We Deliver <span>More</span>
                                </h1>
                                <p className="brand-description">
                                    Solusi Logistik Terpercaya untuk Indonesia
                                </p>
                                <p className="brand-motto">Bersama Menjadi Lebih Baik</p>
                            </div>

                            <div className="brand-benefits">
                                <div className="benefit-item">
                                    <span className="benefit-icon"><Zap aria-hidden="true" /></span>
                                    <span className="benefit-title">Proses cepat</span>
                                    <span className="benefit-caption">Penanganan lebih efisien</span>
                                </div>
                                <div className="benefit-item">
                                    <span className="benefit-icon"><ShieldCheck aria-hidden="true" /></span>
                                    <span className="benefit-title">Transparan</span>
                                    <span className="benefit-caption">Pantau setiap proses</span>
                                </div>
                                <div className="benefit-item">
                                    <span className="benefit-icon"><ChartNoAxesColumnIncreasing aria-hidden="true" /></span>
                                    <span className="benefit-title">Terukur</span>
                                    <span className="benefit-caption">Data untuk keputusan</span>
                                </div>
                            </div>

                            <div className="brand-scene" aria-hidden="true">
                                <svg className="warehouse-scene" viewBox="0 0 600 290" preserveAspectRatio="xMidYMax slice">
                                    <defs>
                                        <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stopColor="#54B8FF" />
                                            <stop offset="100%" stopColor="#C8E9FF" />
                                        </linearGradient>
                                        <linearGradient id="road" x1="0" y1="0" x2="1" y2="1">
                                            <stop offset="0%" stopColor="#214D87" />
                                            <stop offset="100%" stopColor="#102E5C" />
                                        </linearGradient>
                                    </defs>
                                    <path d="M0 85 122 18l115 62 120-78 243 92v196H0Z" fill="url(#sky)" />
                                    <path d="m0 150 133-70 129 59 132-96 206 72v175H0Z" fill="#D8EEFF" opacity=".56" />
                                    <path d="m310 116 152-64 138 44v122H310Z" fill="#F5FAFF" />
                                    <path d="m310 116 152-64v35l-152 63Z" fill="#A8D6FB" />
                                    <path d="m478 72 122 24v122H478Z" fill="#EAF6FF" />
                                    <path d="M0 206c106-34 198-45 286-29 99 18 196-3 314-39v152H0Z" fill="url(#road)" />
                                    <path d="M0 216c107-33 191-42 279-28 96 15 194-2 321-42" fill="none" stroke="#F1FF5E" strokeWidth="6" opacity=".86" />
                                    <g fill="#286BB2" opacity=".7">
                                        <path d="M351 128h25v52h-25zM389 111h25v69h-25zM427 94h25v86h-25z" />
                                        <path d="M497 112h18v34h-18zM526 118h18v34h-18zM555 124h18v34h-18z" />
                                    </g>
                                    <g transform="translate(54 159)">
                                        <path d="M18 32h109V92H18z" fill="#FFD31A" />
                                        <path d="m127 49 35 7 27 30v6h-62z" fill="#F6B900" />
                                        <path d="M146 58h19l17 21h-36z" fill="#C8E9FF" />
                                        <path d="M25 39h83v20H25z" fill="#1757B5" />
                                        <text x="32" y="53" fill="#fff" fontSize="12" fontWeight="700">WAHANA</text>
                                        <circle cx="52" cy="94" r="13" fill="#142C4B" />
                                        <circle cx="52" cy="94" r="6" fill="#D6E2EF" />
                                        <circle cx="160" cy="94" r="13" fill="#142C4B" />
                                        <circle cx="160" cy="94" r="6" fill="#D6E2EF" />
                                    </g>
                                </svg>
                                <img
                                    src="/assets/wahana-mascot-login.png"
                                    alt=""
                                    className="brand-mascot"
                                />
                            </div>
                        </section>

                        <section className="login-form-panel" aria-labelledby="login-heading">
                            <div className="login-form-content">
                                <img
                                    src="/assets/wahana-logo-transparent.png"
                                    alt="Wahana Express"
                                    className="login-form-logo"
                                />
                                <div className="form-welcome-icon">
                                    <UserRound aria-hidden="true" size={24} strokeWidth={1.7} />
                                </div>
                                <div className="login-form-heading">
                                    <p className="login-eyebrow">
                                        Selamat datang kembali
                                    </p>
                                    <h2 id="login-heading">
                                        Login
                                    </h2>
                                    <p className="login-description">
                                        Masuk ke akun Anda untuk melanjutkan.
                                    </p>
                                </div>

                                <form action={loginUrl} method="post" onSubmit={submit} noValidate>
                                    <input type="hidden" name="_token" value={csrfToken} />
                                    <div className="login-fields">
                                        <div className="login-field">
                                            <label htmlFor="login" className="login-label">
                                                {usernameLoginAvailable ? 'Email / Username' : 'Email'}
                                            </label>
                                            <div className="login-input-wrap">
                                                <Mail aria-hidden="true" className="login-input-icon" strokeWidth={1.8} />
                                                <input
                                                    id="login"
                                                    name="login"
                                                    type="text"
                                                    autoComplete="username"
                                                    autoCapitalize="none"
                                                    spellCheck={false}
                                                    placeholder={usernameLoginAvailable ? 'nama@wahana.com atau username' : 'nama@wahana.com'}
                                                    value={form.data.login}
                                                    onChange={(event) => form.setData('login', event.target.value)}
                                                    aria-invalid={Boolean(form.errors.login)}
                                                    aria-describedby={form.errors.login ? 'login-error' : undefined}
                                                    className="login-input"
                                                    required
                                                />
                                            </div>
                                            {form.errors.login && (
                                                <p id="login-error" role="alert" className="login-error">
                                                    {form.errors.login}
                                                </p>
                                            )}
                                        </div>

                                        <div className="login-field">
                                            <label htmlFor="password" className="login-label">
                                                Password
                                            </label>
                                            <div className="login-input-wrap">
                                                <LockKeyhole aria-hidden="true" className="login-input-icon" strokeWidth={1.8} />
                                                <input
                                                    id="password"
                                                    name="password"
                                                    type={passwordVisible ? 'text' : 'password'}
                                                    autoComplete="current-password"
                                                    placeholder="Masukkan password Anda"
                                                    value={form.data.password}
                                                    onChange={(event) => form.setData('password', event.target.value)}
                                                    aria-invalid={Boolean(form.errors.password)}
                                                    aria-describedby={form.errors.password ? 'password-error' : undefined}
                                                    className="login-input login-password-input"
                                                    required
                                                />
                                                <button
                                                    type="button"
                                                    onClick={() => setPasswordVisible((visible) => !visible)}
                                                    aria-label={passwordVisible ? 'Sembunyikan password' : 'Tampilkan password'}
                                                    aria-pressed={passwordVisible}
                                                    className="password-toggle"
                                                >
                                                    {passwordVisible ? (
                                                        <EyeOff aria-hidden="true" className="h-4 w-4" />
                                                    ) : (
                                                        <Eye aria-hidden="true" className="h-4 w-4" />
                                                    )}
                                                </button>
                                            </div>
                                            {form.errors.password && (
                                                <p id="password-error" role="alert" className="login-error">
                                                    {form.errors.password}
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    <div className="login-options">
                                        <label htmlFor="remember" className="login-remember">
                                            <input
                                                id="remember"
                                                name="remember"
                                                type="checkbox"
                                                checked={form.data.remember}
                                                onChange={(event) => form.setData('remember', event.target.checked)}
                                                className="login-checkbox"
                                            />
                                            Ingat saya
                                        </label>
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="login-submit"
                                    >
                                        {form.processing ? (
                                            <LoaderCircle aria-hidden="true" className="h-4 w-4 animate-spin" />
                                        ) : (
                                            <LogIn aria-hidden="true" className="h-4 w-4" />
                                        )}
                                        {form.processing ? 'Memproses...' : 'Masuk'}
                                        {!form.processing && <ArrowRight aria-hidden="true" className="ml-1 h-4 w-4" />}
                                    </button>
                                </form>

                                <div className="login-security-note">
                                    <ShieldCheck aria-hidden="true" size={18} />
                                    <span>Akses aman dan terpercaya bersama Wahana Express.</span>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </main>
        </>
    );
}

