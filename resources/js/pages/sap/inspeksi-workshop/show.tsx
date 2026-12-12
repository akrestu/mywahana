import { INSPEKSI } from '@/components/inspeksi/checklists';
import { InspeksiDetail } from '@/components/inspeksi/inspeksi-detail';
import type { InspeksiRecord } from '@/components/inspeksi/inspeksi-detail';

type Props = {
    record: InspeksiRecord;
    is_ri: boolean;
    is_pic?: boolean;
    is_owner?: boolean;
    terkirim?: boolean;
};

export default function InspeksiWorkshopShow({
    record,
    is_ri,
    is_pic,
    is_owner,
    terkirim,
}: Props) {
    return (
        <InspeksiDetail
            config={INSPEKSI.workshop}
            record={record}
            isRi={is_ri}
            isPic={is_pic}
            isOwner={is_owner}
            terkirim={terkirim}
        />
    );
}
