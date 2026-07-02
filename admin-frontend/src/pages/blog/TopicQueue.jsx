import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import StatusBadge from '../../components/StatusBadge'
import FormField, { TextInput, Textarea, Select } from '../../components/FormField'

const LANGUAGES = [
  { key: 'fa', label: 'فارسی' },
  { key: 'en', label: 'انگلیسی' },
  { key: 'ar', label: 'عربی' },
]

const LENGTH_OPTIONS = [
  { value: 'short', label: 'کوتاه' },
  { value: 'medium', label: 'متوسط' },
  { value: 'long', label: 'بلند' },
]

const STATUS_OPTIONS = [
  { value: '', label: 'همه وضعیت‌ها' },
  { value: 'pending', label: 'در انتظار' },
  { value: 'queued', label: 'در صف' },
  { value: 'done', label: 'انجام‌شده' },
  { value: 'failed', label: 'ناموفق' },
]

function emptyForm() {
  return {
    category_id: '',
    topic: '',
    target_languages: ['fa'],
    priority: 5,
    length_target: 'medium',
    keywords: '',
    tone: '',
    custom_instructions: '',
    images_count: 1,
    publish_after_generation: 'draft',
  }
}

export default function BlogTopicQueue() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_blog')
  const canGenerate = hasPermission('manage_ai_settings')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [page, setPage] = useState(1)
  const [statusFilter, setStatusFilter] = useState('')

  const [categories, setCategories] = useState([])

  const [panelOpen, setPanelOpen] = useState(false)
  const [editId, setEditId] = useState(null)
  const [form, setForm] = useState(emptyForm())
  const [submitting, setSubmitting] = useState(false)
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)
  const [generatingId, setGeneratingId] = useState(null)

  useEffect(() => {
    api
      .get('/blog-categories', { per_page: 200 })
      .then((res) => setCategories(res.data || []))
      .catch(() => {})
  }, [])

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (statusFilter) params.status = statusFilter
      const res = await api.get('/blog-topics', params)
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

  const openCreate = () => {
    setEditId(null)
    setForm(emptyForm())
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  const openEdit = (row) => {
    setEditId(row.id)
    setForm({
      category_id: row.category_id || '',
      topic: row.topic || '',
      target_languages: (row.target_languages || 'fa').split(',').map((s) => s.trim()).filter(Boolean),
      priority: row.priority ?? 5,
      length_target: row.length_target || 'medium',
      keywords: row.keywords || '',
      tone: row.tone || '',
      custom_instructions: row.custom_instructions || '',
      images_count: row.images_count ?? 1,
      publish_after_generation: row.publish_after_generation || 'draft',
    })
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  const toggleLanguage = (lang) => {
    setForm((f) => {
      const has = f.target_languages.includes(lang)
      const next = has ? f.target_languages.filter((l) => l !== lang) : [...f.target_languages, lang]
      return { ...f, target_languages: next }
    })
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})

    if (!form.topic.trim()) {
      setFieldErrors({ topic: ['موضوع الزامی است.'] })
      return
    }

    setSubmitting(true)
    try {
      const payload = {
        category_id: form.category_id || null,
        topic: form.topic,
        target_languages: form.target_languages.join(','),
        priority: Number(form.priority) || 5,
        length_target: form.length_target,
        keywords: form.keywords || null,
        tone: form.tone || null,
        custom_instructions: form.custom_instructions || null,
        images_count: Number(form.images_count) || 0,
        publish_after_generation: form.publish_after_generation,
      }
      if (editId) {
        await api.put(`/blog-topics/${editId}`, payload)
      } else {
        await api.post('/blog-topics', payload)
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
      await api.delete(`/blog-topics/${deleteTarget.id}`)
      setDeleteTarget(null)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      setDeleteTarget(null)
    } finally {
      setDeleting(false)
    }
  }

  const handleGenerate = async (row) => {
    setError('')
    setGeneratingId(row.id)
    try {
      await api.post(`/blog-topics/${row.id}/generate`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setGeneratingId(null)
    }
  }

  const categoryName = (categoryId) => {
    const cat = categories.find((c) => String(c.id) === String(categoryId))
    return cat?.translations?.fa?.name || '-'
  }

  const columns = [
    { key: 'topic', label: 'موضوع' },
    { key: 'category', label: 'دسته‌بندی', render: (row) => categoryName(row.category_id) },
    { key: 'priority', label: 'اولویت' },
    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={row.status} /> },
    {
      key: 'actions',
      label: 'عملیات',
      render: (row) => (
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          {canManage ? (
            <>
              <button type="button" className="btn btn-outline btn-sm" onClick={() => openEdit(row)}>
                ویرایش
              </button>
              <button type="button" className="btn btn-danger btn-sm" onClick={() => setDeleteTarget(row)}>
                حذف
              </button>
            </>
          ) : null}
          {canGenerate ? (
            <button type="button" className="btn btn-accent btn-sm" disabled={generatingId === row.id} onClick={() => handleGenerate(row)}>
              {generatingId === row.id ? 'در حال تولید...' : 'تولید محتوا'}
            </button>
          ) : null}
        </div>
      ),
    },
  ]

  return (
    <div>
      <div className="card-header">
        <h2>صف موضوعات تولید محتوا</h2>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            افزودن موضوع
          </button>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      {panelOpen ? (
        <div className="card">
          <h3 style={{ marginBottom: 14 }}>{editId ? 'ویرایش موضوع' : 'موضوع جدید'}</h3>
          {formError ? <div className="alert alert-danger">{formError}</div> : null}

          <form onSubmit={handleSubmit}>
            <div className="form-grid">
              <FormField label="موضوع" htmlFor="topic" required error={fieldErrors.topic?.[0]}>
                <TextInput id="topic" invalid={!!fieldErrors.topic} value={form.topic} onChange={(e) => setForm((f) => ({ ...f, topic: e.target.value }))} />
              </FormField>

              <FormField label="دسته‌بندی" htmlFor="category_id" error={fieldErrors.category_id?.[0]}>
                <Select id="category_id" value={form.category_id} onChange={(e) => setForm((f) => ({ ...f, category_id: e.target.value }))}>
                  <option value="">بدون دسته‌بندی</option>
                  {categories.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.translations?.fa?.name || `#${c.id}`}
                    </option>
                  ))}
                </Select>
              </FormField>

              <FormField label="اولویت (۱ تا ۱۰)" htmlFor="priority" error={fieldErrors.priority?.[0]}>
                <TextInput id="priority" type="number" min={1} max={10} value={form.priority} onChange={(e) => setForm((f) => ({ ...f, priority: e.target.value }))} />
              </FormField>

              <FormField label="طول محتوا" htmlFor="length_target" error={fieldErrors.length_target?.[0]}>
                <Select id="length_target" value={form.length_target} onChange={(e) => setForm((f) => ({ ...f, length_target: e.target.value }))}>
                  {LENGTH_OPTIONS.map((o) => (
                    <option key={o.value} value={o.value}>
                      {o.label}
                    </option>
                  ))}
                </Select>
              </FormField>

              <FormField label="لحن نگارش" htmlFor="tone" error={fieldErrors.tone?.[0]}>
                <TextInput id="tone" value={form.tone} onChange={(e) => setForm((f) => ({ ...f, tone: e.target.value }))} placeholder="مثلا رسمی، دوستانه" />
              </FormField>

              <FormField label="تعداد تصاویر" htmlFor="images_count" error={fieldErrors.images_count?.[0]}>
                <TextInput id="images_count" type="number" min={0} max={10} value={form.images_count} onChange={(e) => setForm((f) => ({ ...f, images_count: e.target.value }))} />
              </FormField>

              <FormField label="وضعیت پس از تولید" htmlFor="publish_after_generation" error={fieldErrors.publish_after_generation?.[0]}>
                <Select
                  id="publish_after_generation"
                  value={form.publish_after_generation}
                  onChange={(e) => setForm((f) => ({ ...f, publish_after_generation: e.target.value }))}
                >
                  <option value="draft">پیش‌نویس</option>
                  <option value="published">انتشار خودکار</option>
                </Select>
              </FormField>
            </div>

            <FormField label="زبان‌های هدف" error={fieldErrors.target_languages?.[0]}>
              <div style={{ display: 'flex', gap: 16 }}>
                {LANGUAGES.map((lang) => (
                  <label key={lang.key} className="checkbox-option">
                    <input type="checkbox" checked={form.target_languages.includes(lang.key)} onChange={() => toggleLanguage(lang.key)} />
                    {lang.label}
                  </label>
                ))}
              </div>
            </FormField>

            <FormField label="کلمات کلیدی (با کاما جدا کنید)" htmlFor="keywords" error={fieldErrors.keywords?.[0]}>
              <TextInput id="keywords" value={form.keywords} onChange={(e) => setForm((f) => ({ ...f, keywords: e.target.value }))} placeholder="مثلا قرآن، تفسیر، آموزش" />
            </FormField>

            <FormField label="دستورالعمل‌های اختصاصی" htmlFor="custom_instructions" error={fieldErrors.custom_instructions?.[0]}>
              <Textarea id="custom_instructions" rows={4} value={form.custom_instructions} onChange={(e) => setForm((f) => ({ ...f, custom_instructions: e.target.value }))} />
            </FormField>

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

        <DataTable columns={columns} rows={rows} loading={loading} meta={meta} onPageChange={setPage} emptyTitle="موضوعی یافت نشد." />
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف موضوع"
        message={`آیا از حذف موضوع «${deleteTarget?.topic || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
