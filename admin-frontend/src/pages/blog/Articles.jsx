import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import StatusBadge from '../../components/StatusBadge'
import JalaliDatePicker from '../../components/JalaliDatePicker'
import { toJalaliString } from '../../utils/jalali'

const STATUS_OPTIONS = [
  { value: '', label: 'همه وضعیت‌ها' },
  { value: 'draft', label: 'پیش‌نویس' },
  { value: 'scheduled', label: 'زمان‌بندی‌شده' },
  { value: 'published', label: 'منتشرشده' },
  { value: 'needs_review', label: 'نیازمند بازبینی' },
]

const LANGUAGE_OPTIONS = [
  { value: '', label: 'همه زبان‌ها' },
  { value: 'fa', label: 'فارسی' },
  { value: 'en', label: 'انگلیسی' },
  { value: 'ar', label: 'عربی' },
]

export default function BlogArticles() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_blog')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)

  const [categories, setCategories] = useState([])
  const [tags, setTags] = useState([])

  const [filters, setFilters] = useState({
    title: '',
    category_id: '',
    tag_id: '',
    language: '',
    status: '',
    author_id: '',
    date_from: '',
    date_to: '',
  })

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)
  const [publishingId, setPublishingId] = useState(null)

  useEffect(() => {
    api
      .get('/blog-categories', { per_page: 200 })
      .then((res) => setCategories(res.data || []))
      .catch(() => {})
    api
      .get('/blog-tags', { per_page: 200 })
      .then((res) => setTags(res.data || []))
      .catch(() => {})
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (filters.title) params.search = filters.title
      if (filters.category_id) params.category_id = filters.category_id
      if (filters.tag_id) params.tag_id = filters.tag_id
      if (filters.language) params.language = filters.language
      if (filters.status) params.status = filters.status
      if (filters.author_id) params.author_id = filters.author_id
      if (filters.date_from) params.date_from = filters.date_from
      if (filters.date_to) params.date_to = filters.date_to
      const res = await api.get('/blog-articles', params)
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page, filters])

  useEffect(() => {
    load()
  }, [load])

  const handleFilterSubmit = (e) => {
    e.preventDefault()
    setPage(1)
    load()
  }

  const setFilter = (key, value) => setFilters((f) => ({ ...f, [key]: value }))

  const handleDelete = async () => {
    if (!deleteTarget) return
    setDeleting(true)
    try {
      await api.delete(`/blog-articles/${deleteTarget.id}`)
      setDeleteTarget(null)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      setDeleteTarget(null)
    } finally {
      setDeleting(false)
    }
  }

  const handleRestore = async (row) => {
    setError('')
    try {
      await api.post(`/blog-articles/${row.id}/restore`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    }
  }

  const handlePublish = async (row) => {
    setError('')
    setPublishingId(row.id)
    try {
      await api.post(`/blog-articles/${row.id}/publish`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setPublishingId(null)
    }
  }

  const categoryName = (categoryId) => {
    const cat = categories.find((c) => String(c.id) === String(categoryId))
    return cat?.translations?.fa?.name || '-'
  }

  const columns = [
    { key: 'title', label: 'عنوان', render: (row) => row.translations?.fa?.title || row.translations?.en?.title || '-' },
    { key: 'category', label: 'دسته‌بندی', render: (row) => categoryName(row.category_id) },
    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={row.status} /> },
    { key: 'created_at', label: 'تاریخ ایجاد', render: (row) => (row.created_at ? toJalaliString(row.created_at) : '-') },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) =>
        canManage ? (
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            {row.deleted_at ? (
              <button type="button" className="btn btn-outline btn-sm" onClick={() => handleRestore(row)}>
                بازیابی
              </button>
            ) : (
              <>
                <Link to={`/blog/articles/${row.id}/edit`} className="btn btn-outline btn-sm">
                  ویرایش
                </Link>
                {row.status === 'draft' ? (
                  <button
                    type="button"
                    className="btn btn-accent btn-sm"
                    disabled={publishingId === row.id}
                    onClick={() => handlePublish(row)}
                  >
                    {publishingId === row.id ? 'در حال انتشار...' : 'انتشار'}
                  </button>
                ) : null}
                <button type="button" className="btn btn-danger btn-sm" onClick={() => setDeleteTarget(row)}>
                  حذف
                </button>
              </>
            )}
          </div>
        ) : (
          '-'
        ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>مقالات بلاگ</h2>
        {canManage ? (
          <Link to="/blog/articles/new" className="btn btn-primary">
            افزودن مقاله
          </Link>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
        <form className="table-toolbar" onSubmit={handleFilterSubmit} style={{ flexWrap: 'wrap' }}>
          <input
            className="form-control"
            placeholder="جستجو بر اساس عنوان..."
            value={filters.title}
            onChange={(e) => setFilter('title', e.target.value)}
          />
          <select className="form-control" value={filters.category_id} onChange={(e) => setFilter('category_id', e.target.value)}>
            <option value="">همه دسته‌بندی‌ها</option>
            {categories.map((c) => (
              <option key={c.id} value={c.id}>
                {c.translations?.fa?.name || `#${c.id}`}
              </option>
            ))}
          </select>
          <select className="form-control" value={filters.tag_id} onChange={(e) => setFilter('tag_id', e.target.value)}>
            <option value="">همه برچسب‌ها</option>
            {tags.map((t) => (
              <option key={t.id} value={t.id}>
                {t.translations?.fa?.name || `#${t.id}`}
              </option>
            ))}
          </select>
          <select className="form-control" value={filters.language} onChange={(e) => setFilter('language', e.target.value)}>
            {LANGUAGE_OPTIONS.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </select>
          <select className="form-control" value={filters.status} onChange={(e) => setFilter('status', e.target.value)}>
            {STATUS_OPTIONS.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </select>
          <input
            className="form-control"
            placeholder="شناسه نویسنده"
            value={filters.author_id}
            onChange={(e) => setFilter('author_id', e.target.value)}
            style={{ width: 120 }}
          />
          <JalaliDatePicker value={filters.date_from} onChange={(v) => setFilter('date_from', v)} placeholder="از تاریخ" />
          <JalaliDatePicker value={filters.date_to} onChange={(v) => setFilter('date_to', v)} placeholder="تا تاریخ" />
          <button type="submit" className="btn btn-outline">
            اعمال فیلتر
          </button>
        </form>

        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPageChange={setPage} emptyTitle="مقاله‌ای یافت نشد." />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف مقاله"
        message={`آیا از حذف مقاله «${deleteTarget?.translations?.fa?.title || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
