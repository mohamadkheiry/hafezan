import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import FormField, { TextInput, Textarea } from '../../components/FormField'

const LOCALES = [
  { key: 'fa', label: 'فارسی' },
  { key: 'en', label: 'انگلیسی' },
  { key: 'ar', label: 'عربی' },
]

const EMPTY_TR = { name: '', description: '', meta_title: '', meta_description: '' }

function emptyForm() {
  return {
    sort_order: 0,
    translations: { fa: { ...EMPTY_TR }, en: { ...EMPTY_TR }, ar: { ...EMPTY_TR } },
  }
}

export default function BlogCategories() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_blog')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)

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
      const res = await api.get('/blog-categories', { page, per_page: 20 })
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

  const openCreate = () => {
    setEditId(null)
    setForm(emptyForm())
    setActiveLocale('fa')
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  const openEdit = (row) => {
    const translations = { fa: { ...EMPTY_TR }, en: { ...EMPTY_TR }, ar: { ...EMPTY_TR } }
    Object.keys(translations).forEach((loc) => {
      if (row.translations && row.translations[loc]) {
        translations[loc] = { ...EMPTY_TR, ...row.translations[loc] }
      }
    })
    setEditId(row.id)
    setForm({ sort_order: row.sort_order ?? 0, translations })
    setActiveLocale('fa')
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  const closePanel = () => {
    setPanelOpen(false)
  }

  const setTrField = (locale, key, value) => {
    setForm((f) => ({
      ...f,
      translations: { ...f.translations, [locale]: { ...f.translations[locale], [key]: value } },
    }))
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
      if (tr.name && tr.name.trim()) {
        translations[key] = tr
      }
    })

    setSubmitting(true)
    try {
      const payload = { sort_order: Number(form.sort_order) || 0, translations }
      if (editId) {
        await api.put(`/blog-categories/${editId}`, payload)
      } else {
        await api.post('/blog-categories', payload)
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
      await api.delete(`/blog-categories/${deleteTarget.id}`)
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
      await api.post(`/blog-categories/${row.id}/restore`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    }
  }

  const columns = [
    { key: 'name', label: 'نام', render: (row) => row.translations?.fa?.name || '-' },
    { key: 'sort_order', label: 'ترتیب نمایش' },
    {
      key: 'status',
      label: 'وضعیت',
      render: (row) => (row.deleted_at ? <span className="badge badge-muted">حذف‌شده</span> : <span className="badge badge-success">فعال</span>),
    },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) =>
        canManage ? (
          <div style={{ display: 'flex', gap: 8 }}>
            {row.deleted_at ? (
              <button type="button" className="btn btn-outline btn-sm" onClick={() => handleRestore(row)}>
                بازیابی
              </button>
            ) : (
              <>
                <button type="button" className="btn btn-outline btn-sm" onClick={() => openEdit(row)}>
                  ویرایش
                </button>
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
        <h2>دسته‌بندی‌های بلاگ</h2>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            افزودن دسته‌بندی
          </button>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      {panelOpen ? (
        <div className="card">
          <h3 style={{ marginBottom: 14 }}>{editId ? 'ویرایش دسته‌بندی' : 'دسته‌بندی جدید'}</h3>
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
                <div className="form-grid">
                  <FormField label="نام" htmlFor={`name-${loc.key}`} required={loc.key === 'fa'} error={loc.key === 'fa' ? fieldErrors.translations?.[0] : null}>
                    <TextInput
                      id={`name-${loc.key}`}
                      value={form.translations[loc.key].name}
                      onChange={(e) => setTrField(loc.key, 'name', e.target.value)}
                    />
                  </FormField>
                  <FormField label="عنوان متا (SEO)" htmlFor={`meta_title-${loc.key}`}>
                    <TextInput
                      id={`meta_title-${loc.key}`}
                      value={form.translations[loc.key].meta_title}
                      onChange={(e) => setTrField(loc.key, 'meta_title', e.target.value)}
                    />
                  </FormField>
                </div>
                <FormField label="توضیحات" htmlFor={`description-${loc.key}`}>
                  <Textarea
                    id={`description-${loc.key}`}
                    rows={3}
                    value={form.translations[loc.key].description}
                    onChange={(e) => setTrField(loc.key, 'description', e.target.value)}
                  />
                </FormField>
                <FormField label="توضیحات متا (SEO)" htmlFor={`meta_description-${loc.key}`}>
                  <Textarea
                    id={`meta_description-${loc.key}`}
                    rows={2}
                    value={form.translations[loc.key].meta_description}
                    onChange={(e) => setTrField(loc.key, 'meta_description', e.target.value)}
                  />
                </FormField>
              </div>
            ))}

            <div className="form-grid">
              <FormField label="ترتیب نمایش" htmlFor="sort_order">
                <TextInput
                  id="sort_order"
                  type="number"
                  value={form.sort_order}
                  onChange={(e) => setForm((f) => ({ ...f, sort_order: e.target.value }))}
                />
              </FormField>
            </div>

            <div className="form-actions">
              <button type="submit" className="btn btn-primary" disabled={submitting}>
                {submitting ? 'در حال ذخیره...' : 'ذخیره'}
              </button>
              <button type="button" className="btn btn-outline" onClick={closePanel} disabled={submitting}>
                انصراف
              </button>
            </div>
          </form>
        </div>
      ) : null}

      <div className="card">
        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPageChange={setPage} emptyTitle="دسته‌بندی‌ای یافت نشد." />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف دسته‌بندی"
        message={`آیا از حذف دسته‌بندی «${deleteTarget?.translations?.fa?.name || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
