export default function ConfirmDialog({
  open,
  title = 'تایید عملیات',
  message = 'آیا از انجام این عملیات اطمینان دارید؟',
  confirmLabel = 'تایید',
  cancelLabel = 'انصراف',
  danger = false,
  loading = false,
  onConfirm,
  onCancel,
}) {
  if (!open) return null
  return (
    <div className="modal-overlay" onClick={onCancel}>
      <div className="modal-box" onClick={(e) => e.stopPropagation()}>
        <h3>{title}</h3>
        <p style={{ color: 'var(--color-text-muted)', fontSize: 13.5 }}>{message}</p>
        <div className="modal-actions">
          <button
            type="button"
            className={danger ? 'btn btn-danger' : 'btn btn-primary'}
            onClick={onConfirm}
            disabled={loading}
          >
            {loading ? 'در حال انجام...' : confirmLabel}
          </button>
          <button type="button" className="btn btn-outline" onClick={onCancel} disabled={loading}>
            {cancelLabel}
          </button>
        </div>
      </div>
    </div>
  )
}
