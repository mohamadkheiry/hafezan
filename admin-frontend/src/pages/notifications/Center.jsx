import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import DataTable from '../../components/DataTable'
import { toJalaliString } from '../../utils/jalali'

export default function NotificationCenter() {
  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [unreadOnly, setUnreadOnly] = useState(false)
  const [markingAll, setMarkingAll] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (unreadOnly) params.unread_only = 1
      const { data, meta: m } = await api.get('/notifications', params)
      setRows(data)
      setMeta(m)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطا در دریافت اعلان‌ها.')
    } finally {
      setLoading(false)
    }
  }, [page, unreadOnly])

  useEffect(() => {
    load()
  }, [load])

  const handleRowClick = async (row) => {
    if (row.is_read) return
    try {
      await api.post(`/notifications/${row.id}/read`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'علامت‌گذاری اعلان با خطا مواجه شد.')
    }
  }

  const handleMarkAllRead = async () => {
    setMarkingAll(true)
    try {
      await api.post('/notifications/read-all')
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'علامت‌گذاری همه اعلان‌ها با خطا مواجه شد.')
    } finally {
      setMarkingAll(false)
    }
  }

  const formatDate = (value) => {
    if (!value) return '-'
    const jalali = toJalaliString(value)
    return jalali || value
  }

  const columns = [
    {
      key: 'title',
      label: 'عنوان',
      render: (row) => (
        <span style={{ fontWeight: row.is_read ? 400 : 700 }}>
          {!row.is_read ? <span style={{ display: 'inline-block', width: 8, height: 8, borderRadius: '50%', background: 'var(--color-danger)', marginLeft: 6 }} /> : null}
          {row.title}
        </span>
      ),
    },
    {
      key: 'message',
      label: 'پیام',
      render: (row) => <span style={{ fontWeight: row.is_read ? 400 : 700 }}>{row.message}</span>,
    },
    { key: 'created_at', label: 'تاریخ', render: (row) => formatDate(row.created_at) },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) =>
        row.is_read ? (
          <span className="badge badge-muted">خوانده‌شده</span>
        ) : (
          <button type="button" className="btn btn-outline btn-sm" onClick={() => handleRowClick(row)}>
            علامت‌گذاری به‌عنوان خوانده‌شده
          </button>
        ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>مرکز اعلان‌ها</h2>
        <button type="button" className="btn btn-outline" onClick={handleMarkAllRead} disabled={markingAll}>
          {markingAll ? 'در حال انجام...' : 'علامت‌گذاری همه به‌عنوان خوانده‌شده'}
        </button>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <div className="table-toolbar">
          <label className="checkbox-option">
            <input
              type="checkbox"
              checked={unreadOnly}
              onChange={(e) => {
                setUnreadOnly(e.target.checked)
                setPage(1)
              }}
            />
            فقط خوانده‌نشده‌ها
          </label>
        </div>

        <DataTable
          columns={columns}
          rows={rows}
          loading={loading}
          meta={meta}
          onPageChange={setPage}
          emptyTitle="اعلانی وجود ندارد."
        />
      </div>
    </div>
  )
}
