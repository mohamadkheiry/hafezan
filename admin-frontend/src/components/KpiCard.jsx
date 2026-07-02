/**
 * KpiCard - a Power BI-style KPI tile.
 *
 * Props:
 *  - label: short Persian caption
 *  - value: main number/string to display large
 *  - tone: 'primary' | 'accent' | 'success' | 'info' | 'warning' | 'danger' (controls gradient hue)
 *  - trend: optional { direction: 'up' | 'down' | 'flat', text: string } small trend indicator
 *  - shape: optional shape for the icon slot, defaults to a plain colored circle ('circle' | 'square' | 'diamond')
 *  - action: optional node rendered below the value (e.g. a button)
 */
export default function KpiCard({ label, value, tone = 'primary', trend, shape = 'circle', action }) {
  const trendClass =
    trend?.direction === 'up' ? 'kpi-trend-up' : trend?.direction === 'down' ? 'kpi-trend-down' : 'kpi-trend-flat'
  const trendArrow = trend?.direction === 'up' ? '▲' : trend?.direction === 'down' ? '▼' : '■'

  return (
    <div className={`kpi-card kpi-tone-${tone}`}>
      <div className={`kpi-shape kpi-shape-${shape}`} aria-hidden="true" />
      <div className="kpi-body">
        <div className="kpi-label">{label}</div>
        <div className="kpi-value">{value}</div>
        {trend ? (
          <div className={`kpi-trend ${trendClass}`}>
            <span className="kpi-trend-arrow">{trendArrow}</span>
            <span>{trend.text}</span>
          </div>
        ) : null}
        {action ? <div className="kpi-action">{action}</div> : null}
      </div>
    </div>
  )
}
