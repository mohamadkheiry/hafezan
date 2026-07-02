import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import DataTable from '../../components/DataTable'
import StatusBadge from '../../components/StatusBadge'
import { toJalaliString } from '../../utils/jalali'

const STATUS_OPTIONS = [
  { value: '', label: 'همه وضعیت‌ها' },
  { value: 'queued', label: 'در صف' },
  { value: 'processing', label: 'در حال پردازش' },
  { value: 'completed', label: 'تکمیل‌شده' },
  { value: 'failed', label: 'ناموفق' },
  { value: 'cancelled', label: 'لغوشده' },
]

export default function AiJobs() {
  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [statusFilter, setStatusFilter] = useState('')

  const [detailJob, setDetailJob] = useState(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [actingId, setActingId] = useState(null)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (statusFilter) params.status = statusFilter
      const res = await api.get('/ai-jobs', params)
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page, statusFilter])

  useEffect(() => {
    load()
  }, [load])

  const openDetail = async (row) => {
    setDetailLoading(true)
    setDetailJob(row)
    try {
      const res = await api.get(`/ai-jobs/${row.id}`)
      setDetailJob(res.data || row)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setDetailLoading(false)
    }
  }

  const handleRetry = async (row) => {
    setError('')
    setActingId(row.id)
    try {
      await api.post(`/ai-jobs/${row.id}/retry`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setActingId(null)
    }
  }

  const handleCancel = async (row) => {
    setError('')
    setActingId(row.id)
    try {
      await api.post(`/ai-jobs/${row.id}/cancel`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setActingId(null)
    }
  }

  const columns = [
    { key: 'id', label: 'شناسه' },
    { key: 'topic_queue_id', label: 'موضوع', render: (row) => row.topic_queue_id ?? '-' },
    { key: 'article_id', label: 'مقاله', render: (row) => row.article_id ?? '-' },
    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={row.status} /> },
    { key: 'created_at', label: 'تاریخ ایجاد', render: (row) => (row.created_at ? toJalaliString(row.created_at) : '-') },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) => (
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <button type="button" className="btn btn-outline btn-sm" onClick={() => openDetail(row)}>
            جزئیات
          </button>
          {row.status === 'failed' ? (
            <button type="button" className="btn btn-accent btn-sm" disabled={actingId === row.id} onClick={() => handleRetry(row)}>
              {actingId === row.id ? 'در حال تلاش...' : 'تلاش مجدد'}
            </button>
          ) : null}
          {row.status === 'queued' || row.status === 'processing' ? (
            <button type="button" className="btn btn-danger btn-sm" disabled={actingId === row.id} onClick={() => handleCancel(row)}>
              {actingId === row.id ? 'در حال لغو...' : 'لغو'}
            </button>
          ) : null}
        </div>
      ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>وظایف تولید محتوا با هوش مصنوعی</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <div className="table-toolbar">
          <select
            className="form-control"
            value={statusFilter}
            onChange={(e) => {
              setStatusFilter(e.target.value)
              setPage(1)
            }}
          >
            {STATUS_OPTIONS.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </select>
        </div>

        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPageChange={setPage} emptyTitle="وظیفه‌ای یافت نشد." />
      </div>

      {detailJob ? (
        <div className="modal-overlay" onClick={() => setDetailJob(null)}>
          <div className="modal-box" style={{ maxWidth: 640 }} onClick={(e) => e.stopPropagation()}>
            <h3>جزئیات وظیفه #{detailJob.id}</h3>
            {detailLoading ? (
              <p style={{ color: 'var(--color-text-muted)' }}>در حال بارگذاری...</p>
            ) : (
              <div style={{ maxHeight: 420, overflowY: 'auto' }}>
                <table className="data-table" style={{ width: '100%' }}>
                  <tbody>
                    {Object.entries(detailJob)
                      .filter(([key]) => key !== 'images')
                      .map(([key, value]) => (
                        <tr key={key}>
                          <td style={{ fontWeight: 700, width: '35%', verticalAlign: 'top' }}>{key}</td>
                          <td style={{ wordBreak: 'break-word', whiteSpace: 'pre-wrap' }}>
                            {value === null || value === undefined || value === ''
                              ? '-'
                              : typeof value === 'object'
                              ? JSON.stringify(value)
                              : String(value)}
                          </td>
                        </tr>
                      ))}
                  </tbody>
                </table>

                {Array.isArray(detailJob.images) && detailJob.images.length > 0 ? (
                  <div style={{ marginTop: 14 }}>
                    <div className="form-section-title">تصاویر</div>
                    <table className="data-table" style={{ width: '100%' }}>
                      <tbody>
                        {detailJob.images.map((img, idx) => (
                          <tr key={img.id ?? idx}>
                            <td style={{ wordBreak: 'break-word', whiteSpace: 'pre-wrap' }}>{JSON.stringify(img)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                ) : null}
              </div>
            )}
            <div className="modal-actions">
              <button type="button" className="btn btn-outline" onClick={() => setDetailJob(null)}>
                بستن
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}
