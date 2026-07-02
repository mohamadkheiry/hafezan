import EmptyState from './EmptyState'
import LoadingSpinner from './LoadingSpinner'

/**
 * columns: [{ key, label, sortable, render(row) }]
 * meta: { current_page, per_page, total, last_page } (server pagination envelope)
 */
export default function DataTable({
  columns,
  rows,
  loading,
  meta,
  sort,
  onSortChange,
  onPageChange,
  emptyTitle,
}) {
  if (loading) return <LoadingSpinner />
  if (!rows || rows.length === 0) return <EmptyState title={emptyTitle || 'داده‌ای برای نمایش وجود ندارد.'} />

  const currentPage = meta?.current_page || 1
  const lastPage = meta?.last_page || 1

  const pages = []
  const start = Math.max(1, currentPage - 2)
  const end = Math.min(lastPage, start + 4)
  for (let p = start; p <= end; p += 1) pages.push(p)

  return (
    <div>
      <div className="table-wrap">
        <table className="data-table">
          <thead>
            <tr>
              {columns.map((col) => (
                <th
                  key={col.key}
                  className={col.sortable ? 'sortable' : ''}
                  onClick={() => col.sortable && onSortChange && onSortChange(col.key)}
                >
                  {col.label} {col.sortable && sort === col.key ? '▾' : ''}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((row, idx) => (
              <tr key={row.id ?? idx}>
                {columns.map((col) => (
                  <td key={col.key}>{col.render ? col.render(row) : row[col.key]}</td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {meta && lastPage > 1 ? (
        <div className="pagination">
          <button disabled={currentPage <= 1} onClick={() => onPageChange?.(currentPage - 1)}>
            ›
          </button>
          {start > 1 ? <span>...</span> : null}
          {pages.map((p) => (
            <button key={p} className={p === currentPage ? 'active' : ''} onClick={() => onPageChange?.(p)}>
              {p}
            </button>
          ))}
          {end < lastPage ? <span>...</span> : null}
          <button disabled={currentPage >= lastPage} onClick={() => onPageChange?.(currentPage + 1)}>
            ‹
          </button>
        </div>
      ) : null}
      {meta ? (
        <div style={{ textAlign: 'center', color: 'var(--color-text-muted)', fontSize: 12, marginTop: 6 }}>
          مجموع {meta.total ?? rows.length} مورد
        </div>
      ) : null}
    </div>
  )
}
