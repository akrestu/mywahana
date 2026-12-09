import { Head, router, useForm } from '@inertiajs/react';
import { Copy, Lock, Plus, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { AdminTitle } from '@/components/admin/admin-title';
import {
    adminButtonPrimary,
    DataTable,
    rowClass,
    TableCard,
    TableEmpty,
    theadRowClass,
} from '@/components/admin/data-table';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import { cn } from '@/lib/utils';

type Role = {
    id: number;
    name: string;
    description: string | null;
    is_locked: boolean;
    users_count: number;
    permissions: string[];
};

type CatalogFeature = {
    key: string;
    label: string;
    domain: string;
    actions: string[];
};

type CatalogDomain = { key: string; label: string; features: CatalogFeature[] };

type Props = { roles: Role[]; catalog: CatalogDomain[] };

/** Panel state: an existing role, or a new one (optionally copied from another). */
type PanelState = { mode: 'edit'; role: Role } | { mode: 'new'; copyOf?: Role };

const ACTION_LABEL: Record<string, string> = {
    view: 'Lihat',
    manage: 'Kelola',
};

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold">
            {label}
            {children}
            <InputError message={error} />
        </label>
    );
}

/** Features of a role counted per domain for the list, e.g. "K3 / Safety 4 · HR 1". */
function featureSummary(role: Role, catalog: CatalogDomain[]): string {
    const parts = catalog
        .map((d) => {
            const count = d.features.filter((f) =>
                role.permissions.includes(`${f.key}.view`),
            ).length;

            return count > 0 ? `${d.label} ${count}` : null;
        })
        .filter(Boolean);

    return parts.length > 0 ? parts.join(' · ') : 'Belum ada fitur';
}

/**
 * Permission matrix: one row per feature, a "Lihat" and a "Kelola" column.
 * Ticking Kelola also ticks Lihat; unticking Lihat also unticks Kelola.
 */
function PermissionMatrix({
    catalog,
    value,
    onChange,
    readOnly,
}: {
    catalog: CatalogDomain[];
    value: string[];
    onChange: (next: string[]) => void;
    readOnly: boolean;
}) {
    const toggle = (feature: string, action: string, on: boolean) => {
        const view = `${feature}.view`;
        const manage = `${feature}.manage`;
        let next = value.filter((p) => p !== `${feature}.${action}`);

        if (on) {
            next = [...next, `${feature}.${action}`];

            if (action === 'manage' && !next.includes(view)) {
                next.push(view);
            }
        } else if (action === 'view') {
            next = next.filter((p) => p !== manage);
        }

        onChange(next);
    };

    return (
        <div className="flex flex-col gap-3">
            {catalog.map((domain) => (
                <fieldset
                    key={domain.key}
                    className="overflow-hidden rounded-[14px] border border-border"
                >
                    <legend className="sr-only">{domain.label}</legend>
                    <div className="grid grid-cols-[1fr_56px_56px] items-center bg-muted/50 px-3 py-2 text-[11px] font-bold tracking-[0.08em] text-muted-foreground uppercase">
                        <span>{domain.label}</span>
                        <span className="text-center">Lihat</span>
                        <span className="text-center">Kelola</span>
                    </div>
                    {domain.features.map((f) => (
                        <div
                            key={f.key}
                            className="grid min-h-11 grid-cols-[1fr_56px_56px] items-center border-t border-border px-3 text-[13px]"
                        >
                            <span className="font-medium">{f.label}</span>
                            {['view', 'manage'].map((action) => (
                                <span
                                    key={action}
                                    className="flex justify-center"
                                >
                                    {f.actions.includes(action) ? (
                                        <Checkbox
                                            checked={value.includes(
                                                `${f.key}.${action}`,
                                            )}
                                            disabled={readOnly}
                                            onCheckedChange={(v) =>
                                                toggle(f.key, action, !!v)
                                            }
                                            aria-label={`${ACTION_LABEL[action]} ${f.label} (${domain.label})`}
                                        />
                                    ) : (
                                        <span
                                            className="text-muted-foreground"
                                            aria-hidden
                                        >
                                            —
                                        </span>
                                    )}
                                </span>
                            ))}
                        </div>
                    ))}
                </fieldset>
            ))}
        </div>
    );
}

function RolePanel({
    state,
    catalog,
    canManage,
    onClose,
    onDuplicate,
    onDelete,
}: {
    state: PanelState;
    catalog: CatalogDomain[];
    canManage: boolean;
    onClose: () => void;
    onDuplicate: (r: Role) => void;
    onDelete: (r: Role) => void;
}) {
    const role = state.mode === 'edit' ? state.role : null;
    const source = role ?? (state.mode === 'new' ? state.copyOf : undefined);
    const readOnly = !canManage || !!role?.is_locked;

    const form = useForm({
        name: role?.name ?? (source ? `Salinan ${source.name}` : ''),
        description: source?.description ?? '',
        permissions: source?.permissions ?? ([] as string[]),
    });
    const { data, setData, errors, processing } = form;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };

        if (role) {
            form.put(`/admin/roles/${role.id}`, opts);
        } else {
            form.post('/admin/roles', opts);
        }
    };

    const title = role ? (readOnly ? role.name : 'Edit peran') : 'Tambah peran';

    return (
        <aside
            aria-label={title}
            className="flex w-full flex-col gap-3.5 self-start rounded-lg border border-border bg-card p-5 shadow-[0_20px_48px_oklch(0.191_0_0/0.08)] lg:sticky lg:top-4 lg:max-w-[400px] lg:flex-[1_1_340px]"
        >
            <div className="flex items-center justify-between">
                <h2 className="text-[17px] font-bold">{title}</h2>
                <button
                    type="button"
                    onClick={onClose}
                    aria-label="Tutup panel"
                    className="flex size-9 items-center justify-center rounded-full bg-background hover:bg-muted"
                >
                    <X className="size-4" />
                </button>
            </div>

            {role?.is_locked && (
                <p className="flex items-start gap-2 rounded-[14px] bg-muted px-3 py-2.5 text-[13px] text-muted-foreground">
                    <Lock className="mt-0.5 size-4 shrink-0" />
                    Peran bawaan: selalu memegang semua fitur, termasuk fitur
                    baru. Tidak dapat diubah atau dihapus.
                </p>
            )}

            <form onSubmit={submit} className="flex flex-col gap-3.5">
                <Field label="Nama peran" error={errors.name}>
                    <Input
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Admin K3 Site"
                        className="h-11 rounded-[14px]"
                        disabled={readOnly}
                        required
                    />
                </Field>
                <Field label="Deskripsi" error={errors.description}>
                    <Input
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        placeholder="Opsional"
                        className="h-11 rounded-[14px]"
                        disabled={readOnly}
                    />
                </Field>

                <div className="flex flex-col gap-1.5">
                    <p className="text-[13px] font-semibold">Fitur</p>
                    <p className="text-xs text-muted-foreground">
                        Lihat: buka halaman dan ekspor. Kelola: hapus, ubah
                        status, dan ubah data master.
                    </p>
                    <PermissionMatrix
                        catalog={catalog}
                        value={data.permissions}
                        onChange={(next) => setData('permissions', next)}
                        readOnly={readOnly}
                    />
                    <InputError message={errors.permissions} />
                </div>

                {!readOnly && (
                    <Button
                        type="submit"
                        className="mt-1 h-11"
                        disabled={processing}
                    >
                        {processing ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                )}

                {role && canManage && (
                    <div className="flex flex-wrap gap-4">
                        <button
                            type="button"
                            onClick={() => onDuplicate(role)}
                            className="inline-flex items-center gap-1.5 text-[13px] font-semibold hover:underline"
                        >
                            <Copy className="size-4" /> Duplikat peran
                        </button>
                        {!role.is_locked && (
                            <button
                                type="button"
                                onClick={() => onDelete(role)}
                                className="inline-flex items-center gap-1.5 text-[13px] font-semibold text-destructive hover:underline"
                            >
                                <Trash2 className="size-4" /> Hapus peran
                            </button>
                        )}
                    </div>
                )}
            </form>
        </aside>
    );
}

export default function AdminRoles({ roles, catalog }: Props) {
    const canManage = useCan()('system.roles.manage');
    const [panel, setPanel] = useState<PanelState | null>(null);
    const [toDelete, setToDelete] = useState<Role | null>(null);
    const [deleting, setDeleting] = useState(false);

    const confirmDelete = () => {
        if (!toDelete) {
            return;
        }

        setDeleting(true);
        router.delete(`/admin/roles/${toDelete.id}`, {
            preserveScroll: true,
            onSuccess: () => setPanel(null),
            onFinish: () => {
                setDeleting(false);
                setToDelete(null);
            },
        });
    };

    const editingId = panel?.mode === 'edit' ? panel.role.id : null;
    const panelKey = !panel
        ? ''
        : panel.mode === 'edit'
          ? `edit-${panel.role.id}`
          : `new-${panel.copyOf?.id ?? 'blank'}`;
    const inUse = (toDelete?.users_count ?? 0) > 0;

    return (
        <>
            <Head title="Peran Admin" />

            <div className="flex flex-col gap-5 pb-10 lg:flex-row lg:items-start">
                <div className="flex min-w-0 flex-col gap-4 lg:flex-[999_1_560px]">
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <AdminTitle
                            eyebrow="Manajemen"
                            title="Peran admin"
                            description="Susun fitur untuk tiap peran, lalu berikan perannya di halaman Pengguna."
                        />
                        {canManage && (
                            <button
                                type="button"
                                onClick={() => setPanel({ mode: 'new' })}
                                className={adminButtonPrimary}
                            >
                                <Plus /> Tambah peran
                            </button>
                        )}
                    </div>

                    <TableCard>
                        {roles.length === 0 ? (
                            <TableEmpty>Belum ada peran.</TableEmpty>
                        ) : (
                            <DataTable className="min-w-[560px]">
                                <thead>
                                    <tr className={theadRowClass}>
                                        <th>Peran</th>
                                        <th>Fitur</th>
                                        <th>Admin</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {roles.map((role) => (
                                        <tr
                                            key={role.id}
                                            onClick={() =>
                                                setPanel({ mode: 'edit', role })
                                            }
                                            className={cn(
                                                'cursor-pointer',
                                                rowClass(editingId === role.id),
                                            )}
                                        >
                                            <td>
                                                <button
                                                    type="button"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        setPanel({
                                                            mode: 'edit',
                                                            role,
                                                        });
                                                    }}
                                                    className="flex items-center gap-2 text-left font-bold hover:underline"
                                                >
                                                    {role.name}
                                                    {role.is_locked && (
                                                        <Lock
                                                            className="size-3.5 text-muted-foreground"
                                                            aria-label="Peran bawaan"
                                                        />
                                                    )}
                                                </button>
                                                {role.description && (
                                                    <span className="block max-w-[280px] truncate text-xs text-muted-foreground">
                                                        {role.description}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="text-muted-foreground">
                                                {role.is_locked
                                                    ? 'Semua fitur'
                                                    : featureSummary(
                                                          role,
                                                          catalog,
                                                      )}
                                            </td>
                                            <td>
                                                <Badge variant="neutral">
                                                    {role.users_count} admin
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </DataTable>
                        )}
                    </TableCard>
                </div>

                {panel && (
                    <RolePanel
                        key={panelKey}
                        state={panel}
                        catalog={catalog}
                        canManage={canManage}
                        onClose={() => setPanel(null)}
                        onDuplicate={(r) =>
                            setPanel({ mode: 'new', copyOf: r })
                        }
                        onDelete={setToDelete}
                    />
                )}
            </div>

            <Dialog
                open={!!toDelete}
                onOpenChange={(open) => !open && setToDelete(null)}
            >
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Hapus peran?</DialogTitle>
                        <DialogDescription>
                            {inUse ? (
                                <span className="text-warning">
                                    Peran <strong>{toDelete?.name}</strong>{' '}
                                    masih dipakai {toDelete?.users_count} admin.
                                    Pindahkan admin tersebut ke peran lain di
                                    halaman Pengguna terlebih dahulu.
                                </span>
                            ) : (
                                <>
                                    Peran <strong>{toDelete?.name}</strong> akan
                                    dihapus.
                                </>
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter className="gap-2">
                        <Button
                            variant="ghost"
                            onClick={() => setToDelete(null)}
                            disabled={deleting}
                        >
                            Batal
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={confirmDelete}
                            disabled={deleting || inUse}
                        >
                            {deleting ? 'Menghapus…' : 'Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
