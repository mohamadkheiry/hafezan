import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import StatusBadge from '../../components/StatusBadge'
import SearchableSelect from '../../components/SearchableSelect'

export default function BranchList() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_branches')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (search) params.search = search
      if (status) params.status = status
      const res = await api.get('/branches', params)
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page, search, status])

  useEffect(() => {
    load()
  }, [load])

  const handleSearchSubmit = (e) => {
    e.preventDefault()
    setPage(1)
    load()
  }

  const handleDelete = async () => {
    if (!deleteTarget) return
    setDeleting(true)
    try {
      await api.delete(`/branches/${deleteTarget.id}`)
      setDeleteTarget(null)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      setDeleteTarget(null)
    } finally {
      setDeleting(false)
    }
  }

  const columns = [
    { key: 'name', label: 'نام شعبه' },
    { key: 'code', label: 'کد شعبه' },
    { key: 'phone', label: 'تلفن', render: (row) => row.phone || '-' },
    { key: 'manager_name', label: 'مسئول شعبه', render: (row) => row.manager_name || '-' },
    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={row.status} /> },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) =>
        canManage ? (
          <div style={{ display: 'flex', gap: 8 }}>
            <Link to={`/branches/${row.id}/edit`} className="btn btn-outline btn-sm">
              ویرایش
            </Link>
            <button type="button" className="btn btn-danger btn-sm" onClick={() => setDeleteTarget(row)}>
              حذف
            </button>
          </div>
        ) : (
          '-'
        ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>شعبه‌ها</h2>
        {canManage ? (
          <Link to="/branches/new" className="btn btn-primary">
            افزودن شعبه
          </Link>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <form className="table-toolbar" onSubmit={handleSearchSubmit}>
          <input
            className="form-control"
            placeholder="جستجو بر اساس نام شعبه..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
          <SearchableSelect
            value={status}
            onChange={(v) => {
              setStatus(v)
              setPage(1)
            }}
            emptyLabel="همه وضعیت‌ها"
            options={[
              { value: 'active', label: 'فعال' },
              { value: 'inactive', label: 'غیرفعال' },
            ]}
          />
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
          emptyTitle="شعبه‌ای یافت نشد."
        />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف شعبه"
        message={`آیا از حذف شعبه «${deleteTarget?.name || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
