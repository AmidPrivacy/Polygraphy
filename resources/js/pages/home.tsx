import { Head, Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    CreditCard,
    LogIn,
    MonitorSmartphone,
    Palette,
    Printer,
    Sparkles,
    Truck,
} from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, editor, login, register } from '@/routes';

type HomeProduct = {
    slug: string;
    name: string;
    width_mm: number;
    height_mm: number;
    from_price_azn: string | null;
    quantities: number[];
    max_template_discount_pct: number;
};

const STEPS = [
    {
        icon: MonitorSmartphone,
        title: 'Məhsulu seçin',
        text: 'Vizit kartı və ya A5 flayer — ölçülər çap üçün hazırdır.',
    },
    {
        icon: Palette,
        title: 'Dizayn edin',
        text: 'Redaktorda mətn, rəng və şəkilləri dəyişin və ya AI-dan dizayn istəyin.',
    },
    {
        icon: CreditCard,
        title: 'Sifariş verin',
        text: 'Tirajı seçin, çatdırılma ünvanını yazın, ödəniş üsulunu seçin.',
    },
    {
        icon: Truck,
        title: 'Çap və çatdırılma',
        text: 'Dizaynınız 300 DPI keyfiyyətlə çap olunur və sizə göndərilir.',
    },
];

const PAYMENTS = [
    {
        icon: CreditCard,
        title: 'Kartdan karta',
        text: 'Köçürmə yoxlanıldıqdan sonra sifariş təsdiqlənir.',
    },
    {
        icon: Printer,
        title: 'Terminal',
        text: 'Mətbəədə kartla ödəyin, sonra çapa başlanır.',
    },
    { icon: Banknote, title: 'Nağd', text: 'Çatdırılma zamanı ödəyin.' },
];

const price = (azn: string) => `${azn.replace('.', ',')} ₼`;

export default function Home({
    products,
    canRegister,
}: {
    products: HomeProduct[];
    canRegister: boolean;
}) {
    const { auth, name } = usePage().props;
    const discount = Math.max(
        0,
        ...products.map((p) => p.max_template_discount_pct),
    );

    return (
        <>
            <Head title="Onlayn çap: vizit kartı və flayer" />
            <div className="min-h-screen bg-background text-foreground">
                <header className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-6 py-5">
                    <Link
                        href="/"
                        className="flex items-center gap-2 font-semibold"
                    >
                        <AppLogoIcon className="h-8 w-auto" />
                    </Link>
                    <nav className="flex items-center gap-2 text-sm">
                        <a
                            href="#products"
                            className="hidden px-3 py-2 text-muted-foreground hover:text-foreground sm:inline"
                        >
                            Məhsullar
                        </a>
                        <a
                            href="#how"
                            className="hidden px-3 py-2 text-muted-foreground hover:text-foreground sm:inline"
                        >
                            Necə işləyir
                        </a>
                        <a
                            href="#payment"
                            className="hidden px-3 py-2 text-muted-foreground hover:text-foreground sm:inline"
                        >
                            Ödəniş
                        </a>
                        {auth.user ? (
                            <Button asChild variant="outline">
                                <Link href={dashboard()}>Panel</Link>
                            </Button>
                        ) : (
                            <>
                                <Button asChild variant="outline">
                                    <Link href={login()}>
                                        <LogIn /> Daxil ol
                                    </Link>
                                </Button>
                                {canRegister && (
                                    <Button
                                        asChild
                                        variant="ghost"
                                        className="hidden sm:inline-flex"
                                    >
                                        <Link href={register()}>Qeydiyyat</Link>
                                    </Button>
                                )}
                            </>
                        )}
                    </nav>
                </header>

                <main>
                    <section className="mx-auto grid max-w-6xl items-center gap-10 px-6 py-16 lg:grid-cols-2 lg:py-24">
                        <div className="space-y-6">
                            <h1 className="text-4xl font-bold tracking-tight text-balance sm:text-5xl">
                                Vizit kartı və flayerinizi bir neçə dəqiqəyə
                                hazırlayın
                            </h1>
                            <p className="text-lg text-muted-foreground">
                                Dizaynı brauzerdə özünüz qurun və ya AI-dan
                                kömək alın. Çapı və çatdırılmanı biz edirik.
                                Qeydiyyat tələb olunmur.
                            </p>
                            <div className="flex flex-wrap gap-3">
                                <Button asChild size="lg">
                                    <Link href={editor()}>
                                        <Sparkles /> Dizayna başla
                                    </Link>
                                </Button>
                                <Button asChild size="lg" variant="outline">
                                    <a href="#products">Qiymətlərə bax</a>
                                </Button>
                            </div>
                        </div>
                        {/* Paper mock-ups in true proportions: a business card over an A5 flyer. */}
                        <div
                            className="relative mx-auto h-80 w-full max-w-md"
                            aria-hidden
                        >
                            <div className="absolute top-0 right-6 aspect-[148/210] h-72 rotate-3 rounded-sm bg-gradient-to-br from-sky-500 to-indigo-600 p-6 shadow-xl">
                                <div className="h-3 w-24 rounded bg-white/80" />
                                <div className="mt-3 h-2 w-32 rounded bg-white/50" />
                                <div className="mt-2 h-2 w-28 rounded bg-white/50" />
                            </div>
                            <div className="absolute bottom-0 left-4 aspect-[90/50] w-64 -rotate-6 rounded-sm bg-card p-5 shadow-2xl ring-1 ring-border">
                                <div className="h-3 w-28 rounded bg-foreground/80" />
                                <div className="mt-2 h-2 w-20 rounded bg-muted-foreground/50" />
                                <div className="mt-6 h-2 w-32 rounded bg-muted-foreground/40" />
                                <div className="mt-1.5 h-2 w-24 rounded bg-muted-foreground/40" />
                            </div>
                        </div>
                    </section>

                    <section
                        id="how"
                        className="border-y border-border bg-muted/30"
                    >
                        <div className="mx-auto max-w-6xl px-6 py-16">
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Necə işləyir
                            </h2>
                            <ol className="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                                {STEPS.map((step, i) => (
                                    <li key={step.title} className="space-y-2">
                                        <div className="flex items-center gap-2 text-sm font-medium text-primary">
                                            <step.icon className="size-5" />{' '}
                                            {i + 1}
                                        </div>
                                        <h3 className="font-semibold">
                                            {step.title}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {step.text}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    <section
                        id="products"
                        className="mx-auto max-w-6xl px-6 py-16"
                    >
                        <h2 className="text-2xl font-semibold tracking-tight">
                            Məhsullar
                        </h2>
                        <div className="mt-8 grid gap-6 md:grid-cols-2">
                            {products.map((product) => (
                                <article
                                    key={product.slug}
                                    className="flex gap-6 rounded-xl border border-border p-6"
                                >
                                    <div className="flex w-24 shrink-0 items-center justify-center">
                                        <div
                                            className="w-full rounded-sm bg-muted ring-1 ring-border"
                                            style={{
                                                aspectRatio: `${product.width_mm} / ${product.height_mm}`,
                                            }}
                                        />
                                    </div>
                                    <div className="flex flex-1 flex-col gap-2">
                                        <h3 className="text-lg font-semibold">
                                            {product.name}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {product.width_mm} ×{' '}
                                            {product.height_mm} mm · tiraj:{' '}
                                            {product.quantities.join(', ')} ədəd
                                        </p>
                                        {product.from_price_azn && (
                                            <p className="text-xl font-semibold">
                                                {price(product.from_price_azn)}
                                                -dan
                                            </p>
                                        )}
                                        <Button
                                            asChild
                                            className="mt-auto w-fit"
                                        >
                                            <Link
                                                href={editor({
                                                    query: {
                                                        product: product.slug,
                                                    },
                                                })}
                                            >
                                                Dizayn et
                                            </Link>
                                        </Button>
                                    </div>
                                </article>
                            ))}
                        </div>
                        {discount > 0 && (
                            <p className="mt-8 rounded-xl bg-primary/5 p-5 text-sm">
                                <strong>
                                    {discount.toString().replace('.', ',')}%-ə
                                    qədər endirim:
                                </strong>{' '}
                                sifariş verərkən dizaynınızı şablon kimi
                                paylaşmağa razılıq verin. Dərc etməzdən əvvəl
                                şəxsi məlumatlar (ad, telefon, e-poçt, şəkillər)
                                silinir.
                            </p>
                        )}
                    </section>

                    <section
                        id="payment"
                        className="border-t border-border bg-muted/30"
                    >
                        <div className="mx-auto max-w-6xl px-6 py-16">
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Ödəniş
                            </h2>
                            <div className="mt-8 grid gap-6 sm:grid-cols-3">
                                {PAYMENTS.map((p) => (
                                    <div key={p.title} className="space-y-2">
                                        <p.icon className="size-5 text-primary" />
                                        <h3 className="font-semibold">
                                            {p.title}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {p.text}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>
                </main>

                <footer className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-8 text-sm text-muted-foreground">
                    <span>
                        © {new Date().getFullYear()} {name}
                    </span>
                    {!auth.user && (
                        <Link href={login()} className="hover:text-foreground">
                            Daxil ol
                        </Link>
                    )}
                </footer>
            </div>
        </>
    );
}
