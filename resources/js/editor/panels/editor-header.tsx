import {
    LayoutGrid,
    LogIn,
    Redo2,
    Save,
    Sparkles,
    Undo2,
    UserPlus,
} from "lucide-react";
import type { MouseEvent, ReactNode } from "react";
import AppLogoMark from "@/components/app-logo-mark";
import { ModelSelector } from "@/components/model-selector";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { cn } from "@/lib/utils";
import { Spinner } from "@/components/ui/spinner";
import { t } from "../strings";
import type { AiAllowance, Product } from "../types";

interface Props {
    products: Product[];
    product: Product;
    title: string;
    hasDesign: boolean;
    dirty: boolean;
    saving: boolean;
    /** An element is outside the bleed box, so the server would refuse the save. */
    autosaveBlocked: boolean;
    autosaveError: string | null;
    canUndo: boolean;
    canRedo: boolean;
    onProduct: (product: Product) => void;
    onTitle: (title: string) => void;
    onUndo: () => void;
    onRedo: () => void;
    onSave: () => void;
    /** null for guests. */
    user: { name: string } | null;
    allowance: AiAllowance | null;
    /** Save first (free), then go to the page; the design stays reachable by ?design=. */
    onNavigate: (href: string) => void;
    /** For login/register: come back to this design afterwards. */
    authHref: (via: "login" | "register") => string;
}

/** A real link (new tab, copy address work), but a plain click saves before leaving. */
function NavLink({
    href,
    onNavigate,
    className,
    title,
    children,
}: {
    href: string;
    onNavigate: (href: string) => void;
    className?: string;
    title?: string;
    children: ReactNode;
}) {
    return (
        <a
            href={href}
            title={title}
            className={cn(
                "inline-flex h-8 items-center gap-1.5 rounded-md px-2.5 text-sm font-medium whitespace-nowrap transition-colors hover:bg-accent hover:text-accent-foreground [&_svg]:size-4",
                className,
            )}
            onClick={(e: MouseEvent<HTMLAnchorElement>) => {
                if (
                    e.button !== 0 ||
                    e.metaKey ||
                    e.ctrlKey ||
                    e.shiftKey ||
                    e.altKey
                ) {
                    return;
                }
                e.preventDefault();
                onNavigate(e.currentTarget.getAttribute("href") ?? href);
            }}
        >
            {children}
        </a>
    );
}

export function EditorHeader(props: Props) {
    const { products, product, title, hasDesign, dirty, saving } = props;
    const status = saveStatus(props);

    return (
        <header className="flex h-14 shrink-0 items-center gap-3 border-b border-border px-4">
            <nav aria-label="Naviqasiya" className="flex items-center gap-1">
                <NavLink
                    href="/"
                    onNavigate={props.onNavigate}
                    title={t.navHome}
                    className="px-1.5"
                >
                    <AppLogoMark className="size-7! shrink-0" />
                    <span className="hidden xl:inline">{t.navHome}</span>
                </NavLink>
            </nav>
            <div className="h-6 w-px bg-border" aria-hidden />

            <select
                aria-label="Məhsul"
                className="h-8 rounded-md border border-input bg-transparent px-2 text-sm disabled:opacity-60"
                value={product.id}
                // A saved design belongs to one product; switching starts a new one.
                onChange={(e) => {
                    const next = products.find(
                        (p) => p.id === Number(e.target.value),
                    );
                    if (
                        next &&
                        (!dirty || window.confirm(t.switchProductConfirm))
                    ) {
                        props.onProduct(next);
                    }
                }}
            >
                {products.map((p) => (
                    <option key={p.id} value={p.id}>
                        {p.name_az} ({p.width_mm}×{p.height_mm} mm)
                    </option>
                ))}
            </select>

            <Input
                aria-label="Ad"
                className="h-8 max-w-64"
                placeholder={t.untitled}
                maxLength={200}
                value={title}
                onChange={(e) => props.onTitle(e.target.value)}
            />

            <div className="ml-auto flex items-center gap-1">
                <Button
                    variant="ghost"
                    size="icon"
                    title={`${t.undo} (Ctrl+Z)`}
                    disabled={!props.canUndo}
                    onClick={props.onUndo}
                >
                    <Undo2 />
                </Button>
                <Button
                    variant="ghost"
                    size="icon"
                    title={`${t.redo} (Ctrl+Shift+Z)`}
                    disabled={!props.canRedo}
                    onClick={props.onRedo}
                >
                    <Redo2 />
                </Button>
                <div className="h-6 w-px bg-border" aria-hidden />
                <ModelSelector />
            </div>

            <span
                className={cn(
                    "max-w-72 truncate text-xs",
                    status.tone === "warn"
                        ? "text-amber-600 dark:text-amber-400"
                        : "text-muted-foreground",
                )}
                title={status.detail}
                aria-live="polite"
            >
                {status.text}
            </span>
            <Button
                size="sm"
                title={`${t.saveFree} (Ctrl+S)`}
                disabled={saving || (!dirty && hasDesign)}
                onClick={props.onSave}
            >
                {saving ? <Spinner /> : <Save />}
                {t.save}
            </Button>

            <div className="h-6 w-px bg-border" aria-hidden />

            {props.user ? (
                <div className="flex items-center gap-1">
                    {props.allowance && (
                        <span
                            className={cn(
                                "inline-flex h-7 items-center gap-1 rounded-full border px-2 text-xs tabular-nums",
                                props.allowance.remaining === 0
                                    ? "border-destructive/40 text-destructive"
                                    : "border-border text-muted-foreground",
                            )}
                            title={t.navCreditsTitle}
                        >
                            <Sparkles className="size-3.5" />
                            {t.navCredits(
                                props.allowance.remaining,
                                props.allowance.limit,
                            )}
                        </span>
                    )}
                    <NavLink
                        href="/dashboard"
                        onNavigate={props.onNavigate}
                        title={props.user.name}
                    >
                        <LayoutGrid />
                        <span className="max-w-32 truncate">
                            {props.user.name}
                        </span>
                        <span className="sr-only">: {t.navPanel}</span>
                    </NavLink>
                </div>
            ) : (
                <div className="flex items-center gap-1">
                    <NavLink
                        href={props.authHref("login")}
                        onNavigate={props.onNavigate}
                    >
                        <LogIn />
                        {t.navLogin}
                    </NavLink>
                    <NavLink
                        href={props.authHref("register")}
                        onNavigate={props.onNavigate}
                        className="border border-input"
                    >
                        <UserPlus />
                        {t.navRegister}
                    </NavLink>
                </div>
            )}
        </header>
    );
}

function saveStatus(props: Props): {
    text: string;
    tone: "muted" | "warn";
    detail?: string;
} {
    if (props.saving) {
        return { text: t.saving, tone: "muted" };
    }
    if (!props.dirty) {
        return {
            text: props.hasDesign ? t.saved : t.notSavedYet,
            tone: "muted",
        };
    }
    if (props.autosaveBlocked) {
        return { text: t.autosavePaused, tone: "warn", detail: t.outsideBleed };
    }
    if (props.autosaveError) {
        return {
            text: t.autosaveFailed,
            tone: "warn",
            detail: props.autosaveError,
        };
    }

    return { text: t.autosavePending, tone: "muted" };
}
