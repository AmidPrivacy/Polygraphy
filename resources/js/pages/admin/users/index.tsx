import { Head, Link, router } from '@inertiajs/react';
import { Pencil, RotateCcw, Search, ShieldCheck, ShieldOff, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import type { FormEvent } from 'react';
import { formatDateTime } from '@/components/admin/labels';
import { Pagination } from '@/components/admin/pagination';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { aiAttempts, index, resetAiAttempts, role, update } from '@/routes/admin/users';
import type { AdminUser, Paginated } from '@/types/admin';

type Filters = {
    search?: string;
    role?: 'admin' | 'customer';
    from?: string;
    to?: string;
};

const ROLE_TABS = [
    { role: undefined, label: 'Hamısı' },
    { role: 'admin', label: 'Adminlər' },
    { role: 'customer', label: 'Müştərilər' },
] as const;

export default function UsersIndex({
    users,
    filters,
    admin_count: adminCount,
}: {
    users: Paginated<AdminUser>;
    filters: Filters;
    admin_count: number;
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [editing, setEditing] = useState<AdminUser | null>(null);
    const [granting, setGranting] = useState<AdminUser | null>(null);
    const [resetting, setResetting] = useState<AdminUser | null>(null);
    const [busyId, setBusyId] = useState<number | null>(null);

    const query = (next: Filters) =>
        Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(
                ([, v]) => v !== undefined && v !== '',
            ),
        );

    const submitSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            index.url({ query: query({ search }) }),
            {},
            { preserveScroll: true },
        );
    };

    const toggleRole = (user: AdminUser) => {
        setBusyId(user.id);
        router.patch(
            role.url(user.id),
            { is_admin: !user.is_admin },
            {
                preserveScroll: true,
                // e.g. a parallel change made this the last admin.
                onError: (errors) =>
                    toast.error(errors.is_admin ?? 'Rol dəyişdirilmədi.'),
                onFinish: () => setBusyId(null),
            },
        );
    };

    const filtered = Boolean(
        filters.search || filters.role || filters.from || filters.to,
    );

    return (
        <>
            <Head title="İstifadəçilər" />
            <div className="space-y-6 p-4">
                <Heading
                    title="İstifadəçilər"
                    description="Qeydiyyatdan keçmiş hesablar. Admin hüququ mətbəə panelinə (sifarişlər, ödənişlər, şablonlar, göstəricilər) giriş verir."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <nav className="flex gap-1" aria-label="Rola görə süz">
                        {ROLE_TABS.map((tab) => (
                            <Button
                                key={tab.label}
                                size="sm"
                                variant={
                                    filters.role === tab.role
                                        ? 'secondary'
                                        : 'ghost'
                                }
                                asChild
                            >
                                <Link
                                    href={index({
                                        query: query({ role: tab.role }),
                                    })}
                                    preserveScroll
                                >
                                    {tab.label}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                    <form
                        onSubmit={submitSearch}
                        className="flex items-center gap-2"
                        role="search"
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Ad və ya e-poçt"
                            aria-label="Ad və ya e-poçt üzrə axtar"
                            className="h-8 w-60"
                        />
                        <Button type="submit" size="sm" variant="outline">
                            <Search /> Axtar
                        </Button>
                    </form>
                </div>

                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">Ad</th>
                                <th className="px-4 py-2 font-medium">
                                    E-poçt
                                </th>
                                <th className="px-4 py-2 font-medium">Rol</th>
                                <th className="px-4 py-2 font-medium">
                                    AI cəhdi
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Qeydiyyat
                                </th>
                                <th className="px-4 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {users.data.map((user) => {
                                const lastAdmin =
                                    user.is_admin && adminCount <= 1;
                                const blocked =
                                    user.is_admin &&
                                    (user.is_current_user || lastAdmin);

                                return (
                                    <tr
                                        key={user.id}
                                        className="border-t border-border"
                                    >
                                        <td className="px-4 py-3">
                                            <div className="font-medium">
                                                {user.name}
                                                {user.is_current_user && (
                                                    <span className="ml-2 text-xs text-muted-foreground">
                                                        (siz)
                                                    </span>
                                                )}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                #{user.id}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div>{user.email}</div>
                                            {user.email_verified_at ===
                                                null && (
                                                <div className="text-xs text-amber-700 dark:text-amber-300">
                                                    Təsdiqlənməyib
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant="secondary"
                                                className={cn(
                                                    'border-transparent',
                                                    user.is_admin
                                                        ? 'bg-sky-100 text-sky-900 dark:bg-sky-500/20 dark:text-sky-200'
                                                        : 'bg-muted text-muted-foreground',
                                                )}
                                            >
                                                {user.is_admin
                                                    ? 'Admin'
                                                    : 'Müştəri'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap">
                                            <span
                                                className={cn(
                                                    'tabular-nums',
                                                    user.ai_generations
                                                        .remaining === 0 &&
                                                        'font-medium text-destructive',
                                                )}
                                                title={`İstifadə olunub: ${user.ai_generations.used}`}
                                            >
                                                {user.ai_generations.remaining}{' '}
                                                / {user.ai_generations.limit}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap text-muted-foreground">
                                            {formatDateTime(user.created_at)}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={
                                                        blocked ||
                                                        busyId === user.id
                                                    }
                                                    title={
                                                        user.is_current_user &&
                                                        user.is_admin
                                                            ? 'Öz adminliyinizi ala bilməzsiniz'
                                                            : lastAdmin
                                                              ? 'Sonuncu adminin adminliyi alına bilməz'
                                                              : undefined
                                                    }
                                                    onClick={() =>
                                                        toggleRole(user)
                                                    }
                                                >
                                                    {user.is_admin ? (
                                                        <>
                                                            <ShieldOff />{' '}
                                                            Adminliyi al
                                                        </>
                                                    ) : (
                                                        <>
                                                            <ShieldCheck />{' '}
                                                            Admin et
                                                        </>
                                                    )}
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setResetting(user)
                                                    }
                                                    disabled={
                                                        user.ai_generations
                                                            .used === 0
                                                    }
                                                    title={
                                                        user.ai_generations
                                                            .used === 0
                                                            ? 'Heç bir cəhd istifadə edilməyib'
                                                            : undefined
                                                    }
                                                >
                                                    <RotateCcw /> Sıfırla
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setGranting(user)
                                                    }
                                                >
                                                    <Sparkles /> Cəhd əlavə et
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setEditing(user)
                                                    }
                                                >
                                                    <Pencil /> Redaktə
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                            {users.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-10 text-center text-muted-foreground"
                                    >
                                        {filtered
                                            ? 'Bu filtrlərə uyğun istifadəçi yoxdur.'
                                            : 'Hələ istifadəçi yoxdur.'}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                <Pagination page={users} />
            </div>

            <EditUserDialog user={editing} onClose={() => setEditing(null)} />
            <AddAttemptsDialog
                user={granting}
                onClose={() => setGranting(null)}
            />
            <ResetAttemptsDialog
                user={resetting}
                onClose={() => setResetting(null)}
            />
        </>
    );
}

function EditUserDialog({
    user,
    onClose,
}: {
    user: AdminUser | null;
    onClose: () => void;
}) {
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!user) {
            return;
        }
        const form = new FormData(e.currentTarget);
        const password = String(form.get('password') ?? '');
        setBusy(true);
        router.put(
            update.url(user.id),
            {
                name: String(form.get('name') ?? ''),
                email: String(form.get('email') ?? ''),
                ...(password !== '' ? { password } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setErrors({});
                    onClose();
                },
                onError: (errs) => setErrors(errs),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <Dialog
            open={user !== null}
            onOpenChange={(open) => {
                if (!open) {
                    setErrors({});
                    onClose();
                }
            }}
        >
            <DialogContent>
                {user && (
                    <form className="space-y-4" onSubmit={submit}>
                        <DialogHeader>
                            <DialogTitle>İstifadəçini redaktə et</DialogTitle>
                            <DialogDescription>
                                Şifrəni dəyişmək istəmirsinizsə, şifrə xanasını
                                boş saxlayın. E-poçt dəyişsə, hesab yenidən
                                təsdiqlənməlidir: yeni ünvana təsdiq linki
                                göndəriləcək.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="user-name">Ad</Label>
                            <Input
                                id="user-name"
                                name="name"
                                defaultValue={user.name}
                                required
                                maxLength={255}
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="user-email">E-poçt</Label>
                            <Input
                                id="user-email"
                                name="email"
                                type="email"
                                defaultValue={user.email}
                                required
                                maxLength={255}
                            />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="user-password">Yeni şifrə</Label>
                            <Input
                                id="user-password"
                                name="password"
                                type="password"
                                autoComplete="new-password"
                                placeholder="Dəyişməmək üçün boş saxlayın"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={onClose}
                            >
                                Ləğv et
                            </Button>
                            <Button type="submit" disabled={busy}>
                                Yadda saxla
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

function ResetAttemptsDialog({
    user,
    onClose,
}: {
    user: AdminUser | null;
    onClose: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!user) {
            return;
        }
        setBusy(true);
        router.post(
            resetAiAttempts.url(user.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setError(undefined);
                    onClose();
                },
                onError: (errs) => setError(errs.message),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <Dialog open={user !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                {user && (
                    <form className="space-y-4" onSubmit={submit}>
                        <DialogHeader>
                            <DialogTitle>AI cəhdlərini sıfırla</DialogTitle>
                            <DialogDescription>
                                {user.name} hesabında istifadə edilmiş{' '}
                                <strong>{user.ai_generations.used}</strong>{' '}
                                cəhdi sıfırlayacaqsınız. Sonra {user.name}
                                in tam <strong>{user.ai_generations.limit}</strong>{' '}
                                cəhdi yenidən istifadə etməsi mümkün olacaq.
                            </DialogDescription>
                        </DialogHeader>

                        {error && (
                            <div className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
                                {error}
                            </div>
                        )}

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={onClose}
                                disabled={busy}
                            >
                                Ləğv et
                            </Button>
                            <Button
                                type="submit"
                                disabled={busy}
                                variant="destructive"
                            >
                                Sıfırla
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

const QUICK_ADD = [1, 2, 5, 10];

function AddAttemptsDialog({
    user,
    onClose,
}: {
    user: AdminUser | null;
    onClose: () => void;
}) {
    const [add, setAdd] = useState('2');
    const [error, setError] = useState<string | undefined>();
    const [busy, setBusy] = useState(false);

    const close = () => {
        setAdd('2');
        setError(undefined);
        onClose();
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!user) {
            return;
        }
        setBusy(true);
        router.post(
            aiAttempts.url(user.id),
            { add: Number(add) },
            {
                preserveScroll: true,
                onSuccess: close,
                onError: (errs) => setError(errs.add),
                onFinish: () => setBusy(false),
            },
        );
    };

    const n = Number(add);
    const valid = Number.isInteger(n) && n >= 1 && n <= 100;

    return (
        <Dialog open={user !== null} onOpenChange={(open) => !open && close()}>
            <DialogContent>
                {user && (
                    <form className="space-y-4" onSubmit={submit}>
                        <DialogHeader>
                            <DialogTitle>AI cəhdi əlavə et</DialogTitle>
                            <DialogDescription>
                                {user.name}: indi {user.ai_generations.remaining}{' '}
                                / {user.ai_generations.limit} qalıb.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="grid gap-2">
                            <Label htmlFor="ai-add">Əlavə olunacaq cəhd</Label>
                            <div className="flex gap-2">
                                <Input
                                    id="ai-add"
                                    type="number"
                                    min={1}
                                    max={100}
                                    step={1}
                                    value={add}
                                    onChange={(e) => setAdd(e.target.value)}
                                    className="w-24"
                                    required
                                />
                                {QUICK_ADD.map((q) => (
                                    <Button
                                        key={q}
                                        type="button"
                                        variant={
                                            add === String(q)
                                                ? 'secondary'
                                                : 'ghost'
                                        }
                                        onClick={() => setAdd(String(q))}
                                    >
                                        +{q}
                                    </Button>
                                ))}
                            </div>
                            <InputError message={error} />
                            {valid && (
                                <p className="text-xs text-muted-foreground">
                                    Sonra: {user.ai_generations.remaining + n} /{' '}
                                    {user.ai_generations.limit + n}
                                </p>
                            )}
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="ghost" onClick={close}>
                                Ləğv et
                            </Button>
                            <Button type="submit" disabled={busy || !valid}>
                                Əlavə et
                            </Button>
                        </DialogFooter>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}
