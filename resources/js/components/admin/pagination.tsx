import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types/admin';

/** Əvvəlki / next links for a paginated resource; keeps the current filters. */
export function Pagination({ page }: { page: Paginated<unknown> }) {
    const { meta, links } = page;
    if (meta.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between gap-4 text-sm text-muted-foreground">
            <span>
                {meta.from}–{meta.to}, cəmi {meta.total}
            </span>
            <div className="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    asChild={links.prev !== null}
                    disabled={links.prev === null}
                >
                    {links.prev ? (
                        <Link href={links.prev} preserveScroll>
                            Əvvəlki
                        </Link>
                    ) : (
                        'Əvvəlki'
                    )}
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    asChild={links.next !== null}
                    disabled={links.next === null}
                >
                    {links.next ? (
                        <Link href={links.next} preserveScroll>
                            Növbəti
                        </Link>
                    ) : (
                        'Növbəti'
                    )}
                </Button>
            </div>
        </div>
    );
}
