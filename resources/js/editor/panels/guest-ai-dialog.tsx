import { LogIn, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { t } from '../strings';

interface Props {
    open: boolean;
    onClose: () => void;
    /** Saves the work and the prompt, then goes to /register or /login. */
    onContinue: (via: 'register' | 'login') => Promise<void>;
}

/** Shown when a guest clicks "Yarat": AI needs an account (2 free attempts). */
export function GuestAiDialog({ open, onClose, onContinue }: Props) {
    const [leaving, setLeaving] = useState<'register' | 'login' | null>(null);

    const go = async (via: 'register' | 'login') => {
        setLeaving(via);
        try {
            await onContinue(via);
        } finally {
            // Still here only if saving failed (that is reported as a toast).
            setLeaving(null);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && !leaving && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader className="items-center text-center sm:text-center">
                    <div className="mb-1 flex size-11 items-center justify-center rounded-full bg-primary/10 text-primary">
                        <Sparkles className="size-5" />
                    </div>
                    <DialogTitle>{t.aiGuestTitle}</DialogTitle>
                    <DialogDescription>{t.aiGuestBody}</DialogDescription>
                </DialogHeader>

                <p className="rounded-md bg-muted px-3 py-2 text-center text-xs text-muted-foreground">
                    {t.aiGuestKeep}
                </p>

                <DialogFooter className="flex-col gap-2 sm:flex-col">
                    <Button
                        type="button"
                        className="w-full"
                        autoFocus
                        disabled={leaving !== null}
                        onClick={() => void go('register')}
                    >
                        {leaving === 'register' ? <Spinner /> : <Sparkles />}
                        {t.aiGuestRegister}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className="w-full"
                        disabled={leaving !== null}
                        onClick={() => void go('login')}
                    >
                        {leaving === 'login' ? <Spinner /> : <LogIn />}
                        {t.aiGuestLogin}
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        className="w-full text-muted-foreground"
                        disabled={leaving !== null}
                        onClick={onClose}
                    >
                        {t.aiGuestStay}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
