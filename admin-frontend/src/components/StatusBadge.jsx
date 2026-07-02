const STATUS_MAP = {
  pending: { label: 'در انتظار تایید', variant: 'warning' },
  approved: { label: 'تایید شده', variant: 'success' },
  rejected: { label: 'رد شده', variant: 'danger' },
  inactive: { label: 'غیرفعال', variant: 'muted' },
  active: { label: 'فعال', variant: 'success' },
  draft: { label: 'پیش‌نویس', variant: 'muted' },
  published: { label: 'منتشرشده', variant: 'success' },
  present: { label: 'حاضر', variant: 'success' },
  excused_absence: { label: 'غیبت موجه', variant: 'warning' },
  unexcused_absence: { label: 'غیبت غیرموجه', variant: 'danger' },
  queued: { label: 'در صف', variant: 'muted' },
  processing: { label: 'در حال پردازش', variant: 'info' },
  completed: { label: 'تکمیل‌شده', variant: 'success' },
  failed: { label: 'ناموفق', variant: 'danger' },
  cancelled: { label: 'لغوشده', variant: 'muted' },
}

export default function StatusBadge({ status, label }) {
  const meta = STATUS_MAP[status] || { label: label || status || '-', variant: 'muted' }
  return <span className={`badge badge-${meta.variant}`}>{label || meta.label}</span>
}
