import { INSPEKSI } from '@/components/inspeksi/checklists';
import { InspeksiApproval } from '@/components/inspeksi/inspeksi-detail';
import type { InspeksiRecord } from '@/components/inspeksi/inspeksi-detail';

type Props = { kind: keyof typeof INSPEKSI; record: InspeksiRecord };

/** PIC area approval, shared by the four inspection types. */
export default function InspeksiApprovalPage({ kind, record }: Props) {
    return <InspeksiApproval config={INSPEKSI[kind]} record={record} />;
}
