import { Head } from '@inertiajs/react';
import AssessmentMonitor from '@/components/admin/AssessmentMonitor';
import type {AssessmentConfig, Props} from '@/components/admin/AssessmentMonitor';

const config: AssessmentConfig = {
    heading: 'HR Assessment',
    subtitle: 'Monitoring & analitik hasil HR assessment seluruh karyawan',
    kpiTotalColor: 'text-info',
    kpiAvgColor: 'text-info',
    lineColor: 'var(--chart-3)',
    route: '/admin/hr-assessment',
    showDeptChart: false,
    showDeptFilter: false,
    showTagsInWeakQuestions: false,
    uncoveredLabel: 'Karyawan Belum HR Assessment',
    uncoveredSecondColLabel: 'Jabatan',
    uncoveredSecondColKey: 'jabatan',
    uncoveredAllDoneMessage: 'Semua karyawan sudah mengikuti HR assessment ✓',
    historyLabel: 'Riwayat HR Assessment',
    exportUrl: '/admin/hr-assessment/export',
    questionStatsExportUrl: '/admin/hr-assessment/export-soal',
    manageQuestionsUrl: '/admin/hr-assessment/questions',
    inductionLabel: 'HR',
    inductionExportUrl: '/admin/induction-attendance/export/hr',
    attendanceShowDept: false,
    belumIndukeShowDept: false,
    belumIndukeAllDoneMessage: 'Semua karyawan sudah induksi HR ✓',
    deleteRoute: '/admin/hr-assessment',
    batchDeleteRoute: '/admin/hr-assessment/batch',
    deleteRangeRoute: '/admin/hr-assessment/delete-range',
    managePermission: 'hr.assessment.manage',
    questionsPermission: 'hr.question-bank.view',
};

export default function AdminHrAssessment(props: Props) {
    return (
        <>
            <Head title="Monitoring HR Assessment" />
            <AssessmentMonitor {...props} config={config} />
        </>
    );
}
