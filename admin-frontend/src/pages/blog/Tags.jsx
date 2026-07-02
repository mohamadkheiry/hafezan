import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import FormField, { TextInput } from '../../components/FormField'

const LOCALES = [
  { key: 'fa', label: 'فارسی' },
  { key: 'en', label: 'انگلیسی' },
  { key: 'ar', label: 'عربی' },
]

function emptyForm() {
  return { translations: { fa: { name: '' }, en: { name: '' }, ar: { name: '' } } }
}

export default function BlogTags() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_blog')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')

  const [panelOpen, setPanelOpen] = useState(false)
  const [editId, setEditId] = useState(null)
  const [activeLocale, setActiveLocale] = useState('fa')
  const [form, setForm] = useState(emptyForm())
  const [submitting, setSubmitting] = useState(false)
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (search) params.search = search
      const res = await api.get('/blog-tags', params)
      setRows(res.data || [])
      setMeta(res.meta || null)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [page, search])

  useEffect(() => {
    load()
  }, [load])

  const handleSearchSubmit = (e) => {
    e.preventDefault()
    setPage(1)
    load()
  }

  const openCreate = () => {
    setEditId(null)
    setForm(emptyForm())
    setActiveLocale('fa')
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  // No single-GET route for tags — reuse the row already present in the fetched list.
  const openEdit = (row) => {
    const translations = { fa: { name: '' }, en: { name: '' }, ar: { name: '' } }
    Object.keys(translations).forEach((loc) => {
      if (row.translations && row.translations[loc]) {
        translations[loc] = { name: row.translations[loc].name || '' }
      }
    })
    setEditId(row.id)
    setForm({ translations })
    setActiveLocale('fa')
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  const setTrField = (locale, value) => {
    setForm((f) => ({ ...f, translations: { ...f.translations, [locale]: { name: value } } }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})

    if (!form.translations.fa.name.trim()) {
      setFieldErrors({ translations: ['نام فارسی الزامی است.'] })
      setActiveLocale('fa')
      return
    }

    const translations = {}
    LOCALES.forEach(({ key }) => {
      const tr = form.translations[key]
      if (tr.name && tr.name.trim()) translations[key] = tr
    })

    setSubmitting(true)
    try {
      const payload = { translations }
      if (editId) {
        await api.put(`/blog-tags/${editId}`, payload)
      } else {
        await api.post('/blog-tags', payload)
      }
      setPanelOpen(false)
      load()
    } catch (err) {
      if (err instanceof ApiError) {
        setFormError(err.message || 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
        setFieldErrors(err.errors || {})
      } else {
        setFormError('خطایی رخ داد. لطفا دوباره تلاش کنید.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  const handleDelete = async () => {
    if (!deleteTarget) return
    setDeleting(true)
    try {
      await api.delete(`/blog-tags/${deleteTarget.id}`)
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
    { key: 'name', label: 'نام', render: (row) => row.translations?.fa?.name || '-' },
    { key: 'slug', label: 'نامک' },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) =>
        canManage ? (
          <div style={{ display: 'flex', gap: 8 }}>
            <button type="button" className="btn btn-outline btn-sm" onClick={() => openEdit(row)}>
              ویرایش
            </button>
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
        <h2>برچسب‌های بلاگ</h2>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            افزودن برچسب
          </button>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      {panelOpen ? (
        <div className="card">
          <h3 style={{ marginBottom: 14 }}>{editId ? 'ویرایش برچسب' : 'برچسب جدید'}</h3>
          {formError ? <div className="alert alert-danger">{formError}</div> : null}

          <form onSubmit={handleSubmit}>
            <div className="tabs">
              {LOCALES.map((loc) => (
                <button
                  key={loc.key}
                  type="button"
                  className={`tab-btn${activeLocale === loc.key ? ' active' : ''}`}
                  onClick={() => setActiveLocale(loc.key)}
                >
                  {loc.label} {loc.key === 'fa' ? '*' : ''}
                </button>
              ))}
            </div>

            {LOCALES.map((loc) => (
              <div key={loc.key} style={{ display: activeLocale === loc.key ? 'block' : 'none' }}>
                <FormField label="نام" htmlFor={`name-${loc.key}`} required={loc.key === 'fa'} error={loc.key === 'fa' ? fieldErrors.translations?.[0] : null}>
                  <TextInput
                    id={`name-${loc.key}`}
                    value={form.translations[loc.key].name}
                    onChange={(e) => setTrField(loc.key, e.target.value)}
                  />
                </FormField>
              </div>
            ))}

            <div className="form-actions">
              <button type="submit" className="btn btn-primary" disabled={submitting}>
                {submitting ? 'در حال ذخیره...' : 'ذخیره'}
              </button>
              <button type="button" className="btn btn-outline" onClick={() => setPanelOpen(false)} disabled={submitting}>
                انصراف
              </button>
            </div>
          </form>
        </div>
      ) : null}

      <div className="card">
        <form className="table-toolbar" onSubmit={handleSearchSubmit}>
          <input
            className="form-control"
            placeholder="جستجو بر اساس نامک..."
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
          <button type="submit" className="btn btn-outline">
            جستجو
          </button>
        </form>

        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPageChange={setPage} emptyTitle="برچسبی یافت نشد." />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف برچسب"
        message={`آیا از حذف برچسب «${deleteTarget?.translations?.fa?.name || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
