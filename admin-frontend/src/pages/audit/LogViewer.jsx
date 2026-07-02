import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import DataTable from '../../components/DataTable'
import { TextInput } from '../../components/FormField'
import JalaliDatePicker from '../../components/JalaliDatePicker'
import { toJalaliString } from '../../utils/jalali'

export default function AuditLogViewer() {
  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)

  const [actionType, setActionType] = useState('')
  const [entityType, setEntityType] = useState('')
  const [actorUserId, setActorUserId] = useState('')
  const [dateFrom, setDateFrom] = useState('')
  const [dateTo, setDateTo] = useState('')

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (actionType) params.action_type = actionType
      if (entityType) params.entity_type = entityType
      if (actorUserId) params.actor_user_id = actorUserId
      if (dateFrom) params.date_from = dateFrom
      if (dateTo) params.date_to = dateTo

      const { data, meta: m } = await api.get('/audit-logs', params)
      setRows(data)
      // Normalize meta shape (page/per_page/total/total_pages) to what DataTable expects.
      setMeta(
        m
          ? {
              current_page: m.page,
              per_page: m.per_page,
              total: m.total,
              last_page: m.total_pages,
            }
          : null
      )
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطا در دریافت گزارش رخدادها.')
    } finally {
      setLoading(false)
    }
  }, [page, actionType, entityType, actorUserId, dateFrom, dateTo])

  useEffect(() => {
    load()
  }, [load])

  const handleSearchSubmit = (e) => {
    e.preventDefault()
    setPage(1)
    load()
  }

  const formatDate = (value) => {
    if (!value) return '-'
    const jalali = toJalaliString(value)
    return jalali ? `${jalali} ${String(value).slice(11, 16)}` : value
  }

  const formatJson = (value) => {
    if (!value) return '-'
    if (typeof value === 'string') return value
    try {
      return JSON.stringify(value)
    } catch {
      return '-'
    }
  }

  const columns = [
    { key: 'created_at', label: 'تاریخ', render: (row) => formatDate(row.created_at) },
    { key: 'actor_name', label: 'کاربر', render: (row) => row.actor_name || (row.actor_user_id ? `#${row.actor_user_id}` : '-') },
    { key: 'action_type', label: 'نوع عملیات' },
    { key: 'entity_type', label: 'موجودیت', render: (row) => (row.entity_type ? `${row.entity_type} #${row.entity_id ?? ''}` : '-') },
    {
      key: 'previous_data',
      label: 'مقدار قبلی',
      render: (row) => (
        <span style={{ fontSize: 11.5, maxWidth: 220, display: 'inline-block', overflow: 'hidden', textOverflow: 'ellipsis' }}>
          {formatJson(row.previous_data)}
        </span>
      ),
    },
    {
      key: 'new_data',
      label: 'مقدار جدید',
      render: (row) => (
        <span style={{ fontSize: 11.5, maxWidth: 220, display: 'inline-block', overflow: 'hidden', textOverflow: 'ellipsis' }}>
          {formatJson(row.new_data)}
        </span>
      ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>گزارش رخدادها (Audit Log)</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <form onSubmit={handleSearchSubmit} className="table-toolbar">
          <TextInput
            placeholder="نوع عملیات (مثلا user.update)"
            value={actionType}
            onChange={(e) => setActionType(e.target.value)}
          />
          <TextInput
            placeholder="نوع موجودیت (مثلا user)"
            value={entityType}
            onChange={(e) => setEntityType(e.target.value)}
          />
          <TextInput
            type="number"
            placeholder="شناسه کاربر عامل"
            value={actorUserId}
            onChange={(e) => setActorUserId(e.target.value)}
            style={{ width: 140 }}
          />
          <JalaliDatePicker value={dateFrom} onChange={(v) => setDateFrom(v)} placeholder="از تاریخ" />
          <JalaliDatePicker value={dateTo} onChange={(v) => setDateTo(v)} placeholder="تا تاریخ" />
          <button type="submit" className="btn btn-primary btn-sm">
            اعمال فیلتر
          </button>
        </form>

        <DataTable
          columns={columns}
          rows={rows}
          loading={loading}
          meta={meta}
          onPageChange={setPage}
          emptyTitle="رخدادی یافت نشد."
        />
      </div>
    </div>
  )
}
