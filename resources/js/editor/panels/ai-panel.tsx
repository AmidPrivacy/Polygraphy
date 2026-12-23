import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useModelSelector } from '@/hooks/use-model-selector';
import { t } from '../strings';
import type { AiAllowance, Design } from '../types';
import { PENDING_PROMPT_KEY } from '../use-design-sync';
import { ChoiceButtons, Section } from './fields';

interface Props {
    design: Design | null;
    /** The account's AI attempts; null for guests (Yarat sends them to log in). */
    allowance: AiAllowance | null;
    /** Pages in the current, possibly unsaved, layout. */
    pageCount: number;
    dirty: boolean;
    generating: boolean;
    onGenerate: (prompt: string, sides: 'single' | 'double', model?: 'haiku' | 'sonnet' | 'opus') => void;
}

export function AiPanel({
    design,
    allowance,
    pageCount,
    dirty,
    generating,
    onGenerate,
}: Props) {
    const { model } = useModelSelector();
    const [prompt, setPrompt] = useState(() => {
        if (typeof window === 'undefined' || allowance === null) {
            return '';
        }
        // Cleared once a generation is sent (the panel may remount before that).
        return sessionStorage.getItem(PENDING_PROMPT_KEY) ?? '';
    });
    const [sides, setSides] = useState<'single' | 'double'>(
        pageCount === 1 ? 'single' : 'double',
    );

    const guest = allowance === null;
    const left = allowance?.remaining ?? 0;
    // Guests may type; clicking Yarat takes them to log in.
    const blocked = !guest && left === 0;
    const editsExisting = design !== null || dirty;
    const valid = prompt.trim().length >= 3;

    return (
        <Section title={t.ai}>
            <form
                className="space-y-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (valid && !blocked && !generating) {
                        onGenerate(prompt.trim(), sides, model);
                    }
                }}
            >
                <textarea
                    aria-label={t.ai}
                    className="min-h-24 w-full rounded-md border border-input bg-transparent px-2 py-1.5 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50"
                    placeholder={t.aiPrompt}
                    value={prompt}
                    maxLength={1000}
                    disabled={generating || blocked}
                    onChange={(e) => setPrompt(e.target.value)}
                />

                {/* Page count is only chosen for a new design; afterwards the layout keeps its pages. */}
                {!editsExisting && (
                    <ChoiceButtons
                        label=""
                        value={sides}
                        onChange={setSides}
                        options={[
                            {
                                value: 'single',
                                label: t.single,
                                title: t.single,
                            },
                            {
                                value: 'double',
                                label: t.double,
                                title: t.double,
                            },
                        ]}
                    />
                )}

                <div className="flex items-center justify-between gap-2">
                    <span
                        className={
                            blocked
                                ? 'text-xs font-medium text-destructive'
                                : 'text-xs text-muted-foreground'
                        }
                        aria-live="polite"
                    >
                        {allowance && t.aiRemaining(left, allowance.limit)}
                    </span>
                    <Button
                        type="submit"
                        size="sm"
                        disabled={!valid || blocked || generating}
                    >
                        {generating ? <Spinner /> : <Sparkles />}
                        {generating ? t.aiGenerating : t.aiGenerate}
                    </Button>
                </div>

                {guest ? (
                    <p className="text-xs text-muted-foreground">
                        {t.aiSignIn}
                    </p>
                ) : blocked ? (
                    <p className="text-xs text-destructive">{t.aiNoneLeft}</p>
                ) : (
                    editsExisting && (
                        <p className="text-xs text-muted-foreground">
                            {t.aiEditsCurrent}
                        </p>
                    )
                )}
            </form>
        </Section>
    );
}
