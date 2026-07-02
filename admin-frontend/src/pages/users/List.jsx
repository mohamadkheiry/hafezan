import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { ApiError, downloadBlob } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import StatusBadge from '../../components/StatusBadge'
import { toJalaliString } from '../../utils/jalali'

const SORT_OPTIONS = [
  { value: 'newest', label: 'جدیدترین' },
  { value: 'oldest', label: 'قدیمی‌ترین' },
  { value: 'alphabetical', label: 'الفبایی' },
  { value: 'status', label: 'وضعیت' },
]

export default function UserList() {
  const { hasPermission, hasRole } = useAuth()
  const canCreate = hasRole('organization_manager') || hasRole('branch_manager') || hasRole('teacher')
  const canManage = hasPermission('manage_users')
  const canApprove = hasPermission('approve_users')
  const isOrgManager = hasRole('organization_manager')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const [branches, setBranches] = useState([])
  const [search, setSearch] = useState('')
  const [branchId, setBranchId] = useState('')
  const [status, setStatus] = useState('')
  const [nationality, setNationality] = useState('')
  const [gender, setGender] = useState('')
  const [sort, setSort] = useState('newest')
  const [page, setPage] = useState(1)

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)
  const [rejectTarget, setRejectTarget] = useState(null)
  const [rejectReason, setRejectReason] = useState('')
  const [rejecting, setRejecting] = useState(false)
  const [actionError, setActionError] = useState('')
  const [busyId, setBusyId] = useState(null)
  const [exporting, setExporting] = useState(false)

  const branchMap = useMemo(() => {
    const m = {}
    branches.forEach((b) => {
      m[b.id] = b.name
    })
    return m
  }, [branches])

  useEffect(() => {
    if (!isOrgManager) return
    api
      .get('/branches', { all: 1 })
      .then((res) => setBranches(res.data || []))
      .catch(() => {})
  }, [isOrgManager])

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20, sort }
      if (search) params.search = search
      if (isOrgManager && branchId) params.branch_id = branchId
      if (status) params.status = status
      if (nationality) params.nationality = nationality
      if (gender) params.gender = gender
      const res = await api.get('/users', params)
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page, sort, search, branchId, status, nationality, gender, isOrgManager])

  useEffect(() => {
    load()
  }, [load])

  const handleSearchSubmit = (e) => {
    e.preventDefault()
    setPage(1)
    load()
  }

  const runAction = async (id, fn, successReload = true) => {
    setActionError('')
    setBusyId(id)
    try {
      await fn()
      if (successReload) load()
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setBusyId(null)
    }
  }

  const handleDelete = async () => {
    if (!deleteTarget) return
    setDeleting(true)
    try {
      await api.delete(`/users/${deleteTarget.id}`)
      setDeleteTarget(null)
      load()
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      setDeleteTarget(null)
    } finally {
      setDeleting(false)
    }
  }

  const handleReject = async () => {
    if (!rejectTarget) return
    setRejecting(true)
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

  const handleExport = async () => {
    setExporting(true)
    setActionError('')
    try {
      const params = {}
      if (search) params.search = search
      if (isOrgManager && branchId) params.branch_id = branchId
      if (status) params.status = status
      if (nationality) params.nationality = nationality
      if (gender) params.gender = gender
      const blob = await api.download('/users/export', params)
      downloadBlob(blob, 'users.xlsx')
    } catch (err) {
      setActionError(err instanceof ApiError ? err.message : 'خطا در دریافت فایل خروجی.')
    } finally {
      setExporting(false)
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
      key: 'branch_id',
      label: 'شعبه',
      render: (row) => branchMap[row.branch_id] || (row.branch_id ? `شعبه #${row.branch_id}` : '-'),
    },
    {
      key: 'nationality',
      label: 'ملیت',
      render: (row) => (row.nationality === 'iranian' ? 'ایرانی' : 'غیرایرانی'),
    },
    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={row.status} /> },
    { key: 'created_at', label: 'تاریخ ثبت', render: (row) => toJalaliString(row.created_at) },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) => {
        const isBusy = busyId === row.id
        return (
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
            <Link to={`/users/${row.id}/edit`} className="btn btn-outline btn-sm">
              ویرایش
            </Link>
            {canApprove && row.status === 'pending' ? (
              <>
                <button
                  type="button"
                  className="btn btn-accent btn-sm"
                  disabled={isBusy}
                  onClick={() => runAction(row.id, () => api.post(`/users/${row.id}/approve`))}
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
              </>
            ) : null}
            {canManage && row.status === 'approved' ? (
              <button
                type="button"
                className="btn btn-outline btn-sm"
                disabled={isBusy}
                onClick={() => runAction(row.id, () => api.post(`/users/${row.id}/deactivate`))}
              >
                غیرفعال‌سازی
              </button>
            ) : null}
            {canManage && (row.status === 'inactive' || row.status === 'rejected') ? (
              <button
                type="button"
                className="btn btn-accent btn-sm"
                disabled={isBusy}
                onClick={() => runAction(row.id, () => api.post(`/users/${row.id}/activate`))}
              >
                فعال‌سازی
              </button>
            ) : null}
            {canManage ? (
              <button
                type="button"
                className="btn btn-danger btn-sm"
                disabled={isBusy}
                onClick={() => setDeleteTarget(row)}
              >
                حذف
              </button>
            ) : null}
          </div>
        )
      },
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>کاربران</h2>
        <div style={{ display: 'flex', gap: 8 }}>
          <button type="button" className="btn btn-outline" onClick={handleExport} disabled={exporting}>
            {exporting ? 'در حال دریافت...' : 'خروجی اکسل'}
          </button>
          {canCreate ? (
            <Link to="/users/new" className="btn btn-primary">
              افزودن کاربر
            </Link>
          ) : null}
        </div>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}
      {actionError ? <div className="alert alert-danger">{actionError}</div> : null}

      <div className="card">
        <form className="table-toolbar" onSubmit={handleSearchSubmit}>
          <input
            className="form-control"
            placeholder="جستجو بر اساس نام، نام کاربری، موبایل یا کد ملی..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
          {isOrgManager ? (
            <select
              className="form-control"
              value={branchId}
              onChange={(e) => {
                setBranchId(e.target.value)
                setPage(1)
              }}
            >
              <option value="">همه شعبه‌ها</option>
              {branches.map((b) => (
                <option key={b.id} value={b.id}>
                  {b.name}
                </option>
              ))}
            </select>
          ) : null}
          <select
            className="form-control"
            value={status}
            onChange={(e) => {
              setStatus(e.target.value)
              setPage(1)
            }}
          >
            <option value="">همه وضعیت‌ها</option>
            <option value="pending">در انتظار تایید</option>
            <option value="approved">تایید شده</option>
            <option value="rejected">رد شده</option>
            <option value="inactive">غیرفعال</option>
          </select>
          <select
            className="form-control"
            value={nationality}
            onChange={(e) => {
              setNationality(e.target.value)
              setPage(1)
            }}
          >
            <option value="">همه ملیت‌ها</option>
            <option value="iranian">ایرانی</option>
            <option value="non_iranian">غیرایرانی</option>
          </select>
          <select
            className="form-control"
            value={gender}
            onChange={(e) => {
              setGender(e.target.value)
              setPage(1)
            }}
          >
            <option value="">همه جنسیت‌ها</option>
            <option value="male">مرد</option>
            <option value="female">زن</option>
          </select>
          <select
            className="form-control"
            value={sort}
            onChange={(e) => {
              setSort(e.target.value)
              setPage(1)
            }}
          >
            {SORT_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>
          <button type="submit" className="btn btn-outline">
            جستجو
          </button>
        </form>

        <DataTable
          columns={columns}
          rows={rows}
          loading={loading}
          meta={meta}
          onPageChange={setPage}
          emptyTitle="کاربری یافت نشد."
        />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف کاربر"
        message={`آیا از حذف کاربر «${deleteTarget?.first_name || ''} ${deleteTarget?.last_name || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />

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
