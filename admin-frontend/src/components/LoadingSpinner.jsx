export default function LoadingSpinner({ label = 'در حال بارگذاری...' }) {
  return (
    <div className="loading-spinner" role="status" aria-live="polite">
      <div className="spinner" />
      {label ? <span style={{ marginRight: 10 }}>{label}</span> : null}
    </div>
  )
}
