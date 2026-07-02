import Icon from './Icon'

export default function EmptyState({ title = 'موردی یافت نشد.', description, icon = 'folder', action }) {
  return (
    <div className="empty-state">
      <div className="icon">{typeof icon === 'string' ? <Icon name={icon} size={32} /> : icon}</div>
      <div style={{ fontWeight: 700, marginBottom: 4 }}>{title}</div>
      {description ? <div style={{ fontSize: 12.5 }}>{description}</div> : null}
      {action ? <div style={{ marginTop: 14 }}>{action}</div> : null}
    </div>
  )
}
