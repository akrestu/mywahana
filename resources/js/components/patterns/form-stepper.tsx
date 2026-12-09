import type { ReactNode } from 'react';

/**
 * Multi-step form frame: progress bar on top, sticky footer with the
 * secondary action on the left and the primary action on the right.
 */
export function FormStepper({
    step,
    total,
    labels,
    children,
    secondary,
    primary,
    missing = [],
}: {
    step: number;
    total: number;
    labels?: string[];
    children: ReactNode;
    secondary?: ReactNode;
    primary: ReactNode;
    /** Required fields still empty: named above the disabled primary action. */
    missing?: string[];
}) {
    const label = labels?.[step - 1];

    return (
        <div className="flex flex-col gap-5">
            <div className="flex flex-col gap-2">
                <div
                    className="flex gap-1.5"
                    role="progressbar"
                    aria-valuemin={1}
                    aria-valuemax={total}
                    aria-valuenow={step}
                    aria-valuetext={
                        label
                            ? `Langkah ${step}: ${label}`
                            : `Langkah ${step} dari ${total}`
                    }
                >
                    {Array.from({ length: total }, (_, i) => (
                        <span
                            key={i}
                            className={`h-1.5 flex-1 rounded-full transition-colors duration-300 ${i < step ? 'bg-foreground' : 'bg-border'}`}
                        />
                    ))}
                </div>
                {label && <p className="text-sm font-semibold">{label}</p>}
            </div>

            <div
                key={step}
                className="flex animate-in flex-col gap-4 duration-300 fade-in-0 slide-in-from-right-4"
            >
                {children}
            </div>

            <div className="sticky bottom-0 z-10 -mx-4 flex flex-wrap gap-3 bg-gradient-to-t from-background via-background to-background/0 px-4 pt-6 pb-[calc(0.75rem+env(safe-area-inset-bottom))] lg:bottom-0 lg:mx-0 lg:px-0">
                <p
                    aria-live="polite"
                    className={
                        missing.length
                            ? 'mx-auto w-fit max-w-full basis-auto rounded-2xl bg-card px-3.5 py-2 text-center text-[13px] text-muted-foreground shadow-[0_4px_16px_oklch(0.191_0_0/0.08)] dark:border'
                            : 'sr-only'
                    }
                >
                    {missing.length > 0 && (
                        <>
                            Belum diisi:{' '}
                            <span className="font-semibold text-foreground">
                                {missing.join(', ')}
                            </span>
                        </>
                    )}
                </p>
                {secondary && (
                    <div className="flex-1 [&>*]:w-full">{secondary}</div>
                )}
                <div className="min-w-0 flex-[2] [&>*]:w-full">{primary}</div>
            </div>
        </div>
    );
}
