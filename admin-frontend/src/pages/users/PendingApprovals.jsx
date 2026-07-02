import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { ApiError } from '../../api/client'
import DataTable from '../../components/DataTable'
import { toJalaliString } from '../../utils/jalali'

export default function PendingApprovals() {
  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)

  const [busyId, setBusyId] = useState(null)
  const [actionError, setActionError] = useState('')
  const [rejectTarget, setRejectTarget] = useState(null)
  const [rejectReason, setRejectReason] = useState('')
  const [rejecting, setRejecting] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const res = await api.get('/users/pending', { page, per_page: 50 })
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page])

  useEffect(() => {
    load()
  }, [load])

  const handleApprove = async (row) => {
    setActionError('')
    setBusyId(row.id)
    try {
      await api.post(`/users/${row.id}/approve`)
      load()
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setBusyId(null)
    }
  }

  const handleReject = async () => {
    if (!rejectTarget) return
    setRejecting(true)
    setActionError('')
    try {
      await api.post(`/users/${rejectTarget.id}/reject`, { reason: rejectReason })
      setRejectTarget(null)
      setRejectReason('')
      load()
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setRejecting(false)
    }
  }

  const columns = [
    {
      key: 'name',
      label: 'نام و نام خانوادگی',
      render: (row) => `${row.first_name || ''} ${row.last_name || ''}`.trim() || '-',
    },
    { key: 'username', label: 'نام کاربری' },
    { key: 'mobile', label: 'موبایل' },
    {
      key: 'nationality',
      label: 'ملیت',
      render: (row) => (row.nationality === 'iranian' ? 'ایرانی' : 'غیرایرانی'),
    },
    { key: 'created_at', label: 'تاریخ ثبت‌نام', render: (row) => toJalaliString(row.created_at) },
    {
      key: 'tajweed_audio',
      label: 'نمونه صوت تجوید',
      render: (row) =>
        row.tajweed_audio_url ? (
          <audio controls preload="none" style={{ height: 32, maxWidth: 220 }} src={row.tajweed_audio_url} />
        ) : (
          <span className="text-muted">-</span>
        ),
    },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) => {
        const isBusy = busyId === row.id
        return (
          <div style={{ display: 'flex', gap: 8 }}>
            <Link to={`/users/${row.id}/edit`} className="btn btn-outline btn-sm">
              مشاهده
            </Link>
            <button
              type="button"
              className="btn btn-accent btn-sm"
              disabled={isBusy}
              onClick={() => handleApprove(row)}
            >
              تایید
            </button>
            <button
              type="button"
              className="btn btn-danger btn-sm"
              disabled={isBusy}
              onClick={() => setRejectTarget(row)}
            >
              رد
            </button>
          </div>
        )
      },
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>درخواست‌های در انتظار تایید</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}
      {actionError ? <div className="alert alert-danger">{actionError}</div> : null}

      <div className="card">
        <DataTable
          columns={columns}
          rows={rows}
          loading={loading}
          meta={meta}
          onPageChange={setPage}
          emptyTitle="درخواستی در انتظار تایید وجود ندارد."
        />
      </div>

      {rejectTarget ? (
        <div className="modal-overlay" onClick={() => setRejectTarget(null)}>
          <div className="modal-box" onClick={(e) => e.stopPropagation()}>
            <h3>رد درخواست کاربر</h3>
            <div className="form-field">
              <label htmlFor="reject_reason">دلیل رد (اختیاری)</label>
              <textarea
                id="reject_reason"
                className="form-control"
                rows={3}
                value={rejectReason}
                onChange={(e) => setRejectReason(e.target.value)}
              />
            </div>
            <div className="modal-actions">
              <button type="button" className="btn btn-danger" onClick={handleReject} disabled={rejecting}>
                {rejecting ? 'در حال ثبت...' : 'رد درخواست'}
              </button>
              <button
                type="button"
                className="btn btn-outline"
                onClick={() => {
                  setRejectTarget(null)
                  setRejectReason('')
                }}
                disabled={rejecting}
              >
                انصراف
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}
