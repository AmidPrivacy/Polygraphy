import { ImagePlus, Square, Trash2, Type } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { t } from '../strings';
import type { Asset } from '../types';
import { Section } from './fields';

interface Props {
    assets: Asset[];
    canAdd: boolean;
    onAddText: () => void;
    onAddRect: () => void;
    onAddIcon: (name: string) => void;
    onAddImage: (asset: Asset) => void;
    onUpload: (file: File) => Promise<Asset | null>;
    onDelete: (assetCode: string) => Promise<void>;
}

export function InsertPanel({
    assets,
    canAdd,
    onAddText,
    onAddRect,
    onAddIcon,
    onAddImage,
    onUpload,
    onDelete,
}: Props) {
    const ICON_NAMES = ['phone', 'mail', 'globe', 'map-pin', 'clock', 'whatsapp', 'instagram', 'linkedin'];
    const fileRef = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [deleting, setDeleting] = useState<string | null>(null);

    const upload = async (file: File) => {
        setUploading(true);
        const asset = await onUpload(file);
        setUploading(false);
        if (asset && canAdd) {
            onAddImage(asset);
        }
    };

    return (
        <>
            <Section title={t.add}>
                <div className="grid grid-cols-3 gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={!canAdd}
                        onClick={onAddText}
                    >
                        <Type /> {t.addText}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={!canAdd}
                        onClick={onAddRect}
                    >
                        <Square /> {t.addRect}
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={!canAdd || uploading}
                        onClick={() => fileRef.current?.click()}
                    >
                        {uploading ? <Spinner /> : <ImagePlus />} {t.addImage}
                    </Button>
                </div>
                {!canAdd && (
                    <p className="text-xs text-destructive">{t.pageFull}</p>
                )}
            </Section>

            <Section title="Icons">
                <div className="grid grid-cols-4 gap-2">
                    {ICON_NAMES.map((name) => (
                        <Button
                            key={name}
                            variant="outline"
                            size="sm"
                            disabled={!canAdd}
                            onClick={() => onAddIcon(name)}
                            title={name}
                            className="text-xs"
                        >
                            {name.charAt(0).toUpperCase()}{name.slice(1).replace('-', '')}
                        </Button>
                    ))}
                </div>
                <input
                    ref={fileRef}
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    className="hidden"
                    onChange={(e) => {
                        const file = e.target.files?.[0];
                        e.target.value = '';
                        if (file) {
                            void upload(file);
                        }
                    }}
                />
            </Section>

            <Section title={t.yourImages}>
                {assets.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        {t.noImages}
                    </p>
                ) : (
                    <div className="grid grid-cols-3 gap-2">
                        {assets.map((asset) => (
                            <div
                                key={asset.asset_code}
                                className="group relative aspect-square"
                            >
                                <button
                                    type="button"
                                    title={asset.original_name}
                                    disabled={!canAdd}
                                    onClick={() => onAddImage(asset)}
                                    className={cn(
                                        'h-full w-full overflow-hidden rounded-md border border-border bg-muted p-1 hover:border-ring disabled:opacity-50',
                                        deleting === asset.asset_code &&
                                            'opacity-50',
                                    )}
                                >
                                    <img
                                        src={asset.url}
                                        alt={asset.original_name}
                                        className="size-full object-contain"
                                    />
                                </button>
                                <button
                                    type="button"
                                    onClick={async (e) => {
                                        e.stopPropagation();
                                        setDeleting(asset.asset_code);
                                        try {
                                            await onDelete(
                                                asset.asset_code,
                                            );
                                        } finally {
                                            setDeleting(null);
                                        }
                                    }}
                                    disabled={
                                        deleting === asset.asset_code
                                    }
                                    className="absolute right-0.5 top-0.5 opacity-0 transition-opacity group-hover:opacity-100 disabled:opacity-50"
                                    title="Şəkili sil"
                                    aria-label="Delete image"
                                >
                                    {deleting === asset.asset_code ? (
                                        <Spinner className="size-4" />
                                    ) : (
                                        <Trash2 className="size-4 rounded bg-destructive p-0.5 text-destructive-foreground shadow-lg" />
                                    )}
                                </button>
                            </div>
                        ))}
                    </div>
                )}
            </Section>
        </>
    );
}
