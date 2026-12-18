import type { FormDataConvertible } from '@inertiajs/core';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatDateTime } from '@/components/admin/labels';
import { LayoutPreview, elementKey } from '@/components/admin/layout-preview';
import { textareaClass } from '@/components/admin/reason-dialog';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { TextElement } from '@/editor/types';
import { approve, index, show } from '@/routes/admin/templates';
import type { Finding, Layout, Template } from '@/types/admin';

const FINDING: Record<Finding['kind'], string> = {
    image: 'Şəkil silindi',
    email: 'E-poçt əvəz edildi',
    url: 'Keçid əvəz edildi',
    handle: 'Sosial şəbəkə adı əvəz edildi',
    phone: 'Telefon nömrəsi əvəz edildi',
};

type TextEdits = Record<string, string>;

/**
 * Inertia's payload type only takes index-signature objects, which typed interfaces
 * like Layout aren't; the request is sent as JSON either way.
 */
const asJson = (value: object): FormDataConvertible =>
    JSON.parse(JSON.stringify(value));

/** The cleaned layout with the admin's text edits applied. */
function applyEdits(layout: Layout, edits: TextEdits): Layout {
    return {
        ...layout,
        pages: layout.pages.map((page, p) => ({
            ...page,
            elements: page.elements.map((el) => {
                const edit = edits[elementKey(p, el.id)];

                return el.type === 'text' && edit !== undefined
                    ? { ...el, text: edit }
                    : el;
            }),
        })),
    };
}

export default function TemplateShow({
    template,
    original,
    cleaned,
    findings,
}: {
    template: Template;
    original: Layout;
    cleaned: Layout;
    findings: Finding[];
}) {
    const { errors } = usePage().props;
    const errorList = Object.values(errors ?? {});
    const approved = template.template_approved;
    const [title, setTitle] = useState(template.title);
    const [edits, setEdits] = useState<TextEdits>({});
    const [busy, setBusy] = useState(false);

    const result = useMemo(() => applyEdits(cleaned, edits), [cleaned, edits]);
    const flagged = useMemo(
        () => new Set(findings.map((f) => elementKey(f.page, f.element_id))),
        [findings],
    );
    const texts = cleaned.pages.flatMap((page, p) =>
        page.elements
            .filter((el): el is TextElement => el.type === 'text')
            .map((el) => ({ el, key: elementKey(p, el.id), side: page.side })),
    );

    const publish = () => {
        setBusy(true);
        router.post(
            approve.url(template.id),
            // Send the edited layout so names and addresses replaced here are published.
            { title, layout_json: asJson(result) },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    return (
        <>
            <Head title={`Şablon: ${template.title}`} />
            <div className="space-y-6 p-4">
                <div className="space-y-1">
                    <Link
                        href={index()}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" /> Şablonlar
                    </Link>
                    <h1 className="text-xl font-semibold tracking-tight">
                        {template.title}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {template.product} · dizayn #{template.id} ·{' '}
                        {approved
                            ? `${formatDateTime(template.template_approved_at)} tarixində #${template.template_copy_id} şablonu kimi təsdiqlənib`
                            : 'yoxlanış gözləyir'}
                    </p>
                </div>

                {errorList.length > 0 && (
                    <AlertError
                        errors={errorList}
                        title="Şablon təsdiqlənmədi."
                    />
                )}

                <div className="grid gap-4 xl:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Müştərinin dizaynı</CardTitle>
                            <CardDescription>
                                Olduğu kimi qalır: müştərinin sifarişi bundan
                                çap olunur. Təmizləmənin dəyişdiyi yerlər
                                narıncı ilə göstərilib.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <LayoutPreview
                                layout={original}
                                highlight={flagged}
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>
                                {approved
                                    ? 'Dərc edilmiş şablon'
                                    : 'Dərc ediləcək versiya'}
                            </CardTitle>
                            <CardDescription>
                                {approved
                                    ? 'Ayrıca nüsxədir; onu dəyişmək müştəriyə təsir etmir.'
                                    : 'Aşağıdakı mətnləri dəyişdikcə yenilənir.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <LayoutPreview
                                layout={approved ? cleaned : result}
                            />
                        </CardContent>
                    </Card>
                </div>

                {!approved && (
                    <div className="grid gap-4 xl:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Avtomatik silinənlər</CardTitle>
                                <CardDescription>
                                    Ad, şirkət adı və ünvanlar avtomatik
                                    tapılmır. Hər mətni yoxlayın və onları
                                    özünüz əvəz edin.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {findings.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Avtomatik heç nə tapılmadı.
                                    </p>
                                ) : (
                                    <ul className="space-y-1 text-sm">
                                        {findings.map((f, i) => (
                                            <li key={i}>
                                                <span className="font-medium">
                                                    {FINDING[f.kind]}
                                                </span>{' '}
                                                <span className="text-muted-foreground">
                                                    ({f.element_id}):{' '}
                                                    {f.original}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Mətnlər və başlıq</CardTitle>
                                <CardDescription>
                                    Şəxsi məlumatları neytral nümunələrlə əvəz
                                    edin (məs. «Ad Soyad», «Ünvan»).
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="title">Şablonun adı</Label>
                                    <Input
                                        id="title"
                                        value={title}
                                        maxLength={200}
                                        onChange={(e) =>
                                            setTitle(e.target.value)
                                        }
                                    />
                                </div>
                                {texts.map(({ el, key, side }) => (
                                    <div key={key} className="grid gap-1.5">
                                        <Label htmlFor={key}>
                                            {el.id}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                (
                                                {side === 'front'
                                                    ? 'ön üz'
                                                    : 'arxa üz'}
                                                )
                                            </span>
                                        </Label>
                                        <textarea
                                            id={key}
                                            className={textareaClass}
                                            maxLength={2000}
                                            value={edits[key] ?? el.text}
                                            onChange={(e) =>
                                                setEdits((prev) => ({
                                                    ...prev,
                                                    [key]: e.target.value,
                                                }))
                                            }
                                        />
                                    </div>
                                ))}
                                <div className="flex items-center gap-3 pt-2">
                                    <Button
                                        onClick={publish}
                                        disabled={busy || title.trim() === ''}
                                    >
                                        <Check /> Təsdiqlə və dərc et
                                    </Button>
                                    <p className="text-xs text-muted-foreground">
                                        Dərcdən əvvəl təmizləmə serverdə bir
                                        daha aparılır.
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </>
    );
}

TemplateShow.layout = (props: { template: Template }) => ({
    breadcrumbs: [
        { title: 'Şablonlar', href: index() },
        { title: props.template.title, href: show(props.template.id) },
    ],
});
