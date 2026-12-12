import type { ComponentProps } from 'react';
import { INSPEKSI } from '@/components/inspeksi/checklists';
import { InspeksiForm } from '@/components/inspeksi/inspeksi-form';

type Props = Omit<ComponentProps<typeof InspeksiForm>, 'config'>;

/** Create form, and the revision form when `record` is given. */
export default function InspeksiWorkshopCreate(props: Props) {
    return <InspeksiForm config={INSPEKSI.workshop} {...props} />;
}
