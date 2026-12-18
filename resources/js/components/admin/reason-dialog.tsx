import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

/** A text field's value from form data (FormData.get can also return a File). */
export const formText = (form: FormData, name: string): string => {
    const value = form.get(name);

    return typeof value === 'string' ? value : '';
};

export const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

/**
 * A button that opens a dialog asking for a reason (kept in the order's history), then
 * calls `onConfirm`. `children` adds extra fields; read them from the form data.
 */
export function ReasonDialog({
    trigger,
    title,
    description,
    confirmLabel,
    required = true,
    destructive = false,
    children,
    onConfirm,
}: {
    trigger: ReactNode;
    title: string;
    description: string;
    confirmLabel: string;
    required?: boolean;
    destructive?: boolean;
    children?: ReactNode;
    onConfirm: (reason: string, form: FormData, done: () => void) => void;
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        const form = new FormData(e.currentTarget);
                        setBusy(true);
                        onConfirm(formText(form, 'reason').trim(), form, () => {
                            setBusy(false);
                            setOpen(false);
                        });
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>{description}</DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-1.5">
                        <Label htmlFor="reason">
                            Səbəb{required ? '' : ' (istəyə bağlı)'}
                        </Label>
                        <textarea
                            id="reason"
                            name="reason"
                            required={required}
                            maxLength={500}
                            className={textareaClass}
                        />
                    </div>
                    {children}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setOpen(false)}
                        >
                            Geri
                        </Button>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={busy}
                        >
                            {confirmLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
