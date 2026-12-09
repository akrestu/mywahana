import { Check, ChevronsUpDown, MapPin } from 'lucide-react';
import { useState } from 'react';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

type SiteComboboxOption = { value: string; label: string };

type SiteComboboxProps = {
    value: string;
    options: SiteComboboxOption[];
    onChange: (value: string) => void;
    placeholder?: string;
};

export function SiteCombobox({
    value,
    options,
    onChange,
    placeholder = 'Pilih site...',
}: SiteComboboxProps) {
    const [open, setOpen] = useState(false);
    const selected = options.find((option) => option.value === value);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <button
                    type="button"
                    role="combobox"
                    aria-expanded={open}
                    className={cn(
                        'flex h-11 w-full min-w-0 items-center justify-between gap-2 rounded-md border border-input bg-field px-4 text-[15px] transition-colors',
                        'focus-visible:border-foreground focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-none dark:focus-visible:border-accent',
                        selected ? 'text-foreground' : 'text-muted-foreground',
                    )}
                >
                    <span className="flex min-w-0 items-center gap-2">
                        <MapPin
                            size={16}
                            className={
                                'shrink-0 text-muted-foreground'
                            }
                        />
                        <span className="truncate">
                            {selected?.label || placeholder}
                        </span>
                    </span>
                    <ChevronsUpDown size={16} className="shrink-0 opacity-50" />
                </button>
            </PopoverTrigger>
            <PopoverContent
                className="w-[var(--radix-popover-trigger-width)] p-0"
                align="start"
            >
                <Command>
                    <CommandInput
                        placeholder="Cari site..."
                        className="h-11 text-base"
                    />
                    <CommandList>
                        <CommandEmpty>Site tidak ditemukan.</CommandEmpty>
                        <CommandGroup>
                            {options.map((option) => (
                                <CommandItem
                                    key={option.value}
                                    value={option.label}
                                    onSelect={() => {
                                        onChange(option.value);
                                        setOpen(false);
                                    }}
                                    className="py-3 text-sm"
                                >
                                    {option.label}
                                    <Check
                                        size={15}
                                        className={cn(
                                            'ml-auto',
                                            value === option.value
                                                ? 'opacity-100'
                                                : 'opacity-0',
                                        )}
                                    />
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
