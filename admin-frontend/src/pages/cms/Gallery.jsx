import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import EmptyState from '../../components/EmptyState'
import LoadingSpinner from '../../components/LoadingSpinner'
import ConfirmDialog from '../../components/ConfirmDialog'
import StatusBadge from '../../components/StatusBadge'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import FileUploadField from '../../components/FileUploadField'
import Icon from '../../components/Icon'
import SearchableSelect from '../../components/SearchableSelect'

const MEDIA_TYPE_LABELS = {
  image: 'تصویر',
  video_upload: 'ویدیوی آپلودی',
  external_video: 'ویدیوی خارجی (لینک)',
}

const MEDIA_TYPE_ICONS = {
  image: 'image',
  video_upload: 'image',
  external_video: 'link',
}

const EMPTY_FORM = {
  title: '',
  media_type: 'image',
  description: '',
  status: 'published',
  external_url: '',
  file: null,
}

export default function Gallery() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_gallery')

  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [reordering, setReordering] = useState(false)

  const [panelOpen, setPanelOpen] = useState(false)
  const [form, setForm] = useState(EMPTY_FORM)
  const [submitting, setSubmitting] = useState(false)
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const res = await api.get('/gallery', { all: 1 })
      setRows(res.data || [])
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load()
  }, [load])

  const openCreate = () => {
    setForm(EMPTY_FORM)
    setFormError('')
    setFieldErrors({})
    setPanelOpen(true)
  }

  const closePanel = () => {
    setPanelOpen(false)
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})
    setSubmitting(true)
    try {
      const fd = new FormData()
      fd.append('title', form.title)
      fd.append('media_type', form.media_type)
      fd.append('status', form.status)
      if (form.description) fd.append('description', form.description)
      if (form.media_type === 'external_video') {
        fd.append('external_url', form.external_url)
      } else if (form.file) {
        fd.append('media', form.file)
      }
      await api.post('/gallery', fd)
      closePanel()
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
      await api.delete(`/gallery/${deleteTarget.id}`)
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
    try {
      await api.post(`/gallery/${row.id}/restore`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    }
  }

  const moveRow = async (index, direction) => {
    const targetIndex = index + direction
    if (targetIndex < 0 || targetIndex >= rows.length) return
    const nextRows = [...rows]
    const [moved] = nextRows.splice(index, 1)
    nextRows.splice(targetIndex, 0, moved)
    setRows(nextRows)
    setReordering(true)
    try {
      await api.post('/gallery/reorder', { order: nextRows.map((r) => r.id) })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      load()
    } finally {
      setReordering(false)
    }
  }

  if (loading) return <LoadingSpinner />

  return (
    <div>
      <div className="card-header">
        <h2>گالری تصاویر و ویدیوها</h2>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            افزودن مورد جدید
          </button>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      {panelOpen ? (
        <div className="card">
          <div className="card-header">
            <h3>افزودن مورد گالری</h3>
          </div>
          {formError ? <div className="alert alert-danger">{formError}</div> : null}
          <form onSubmit={handleSubmit}>
            <div className="form-grid">
              <FormField label="عنوان" htmlFor="title" required error={fieldErrors.title?.[0]}>
                <TextInput
                  id="title"
                  invalid={!!fieldErrors.title}
                  value={form.title}
                  onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))}
                  required
                />
              </FormField>

              <FormField label="وضعیت" htmlFor="status" error={fieldErrors.status?.[0]}>
                <SearchableSelect
                  id="status"
                  invalid={!!fieldErrors.status}
                  value={form.status}
                  onChange={(v) => setForm((f) => ({ ...f, status: v }))}
                  options={[
                    { value: 'published', label: 'منتشرشده' },
                    { value: 'draft', label: 'پیش‌نویس' },
                  ]}
                />
              </FormField>

              <FormField label="نوع رسانه" htmlFor="media_type" error={fieldErrors.media_type?.[0]}>
                <div className="radio-group">
                  {Object.entries(MEDIA_TYPE_LABELS).map(([value, label]) => (
                    <label key={value} className="radio-option">
                      <input
                        type="radio"
                        name="media_type"
                        value={value}
                        checked={form.media_type === value}
                        onChange={() => setForm((f) => ({ ...f, media_type: value, file: null, external_url: '' }))}
                      />
                      {label}
                    </label>
                  ))}
                </div>
              </FormField>

              {form.media_type === 'external_video' ? (
                <FormField
                  label="آدرس ویدیو (URL)"
                  htmlFor="external_url"
                  required
                  hint="مثال: https://www.aparat.com/v/xxxxx"
                  error={fieldErrors.external_url?.[0]}
                >
                  <TextInput
                    id="external_url"
                    invalid={!!fieldErrors.external_url}
                    value={form.external_url}
                    onChange={(e) => setForm((f) => ({ ...f, external_url: e.target.value }))}
                    dir="ltr"
                    style={{ textAlign: 'left' }}
                    required
                  />
                </FormField>
              ) : (
                <FileUploadField
                  id="media"
                  label={form.media_type === 'image' ? 'فایل تصویر' : 'فایل ویدیو'}
                  accept={form.media_type === 'image' ? 'image/jpeg,image/png,image/webp' : 'video/mp4,video/webm,video/quicktime'}
                  required
                  error={fieldErrors.media?.[0]}
                  onChange={(file) => setForm((f) => ({ ...f, file }))}
                />
              )}

              <FormField label="توضیحات" htmlFor="description" error={fieldErrors.description?.[0]}>
                <Textarea
                  id="description"
                  rows={3}
                  invalid={!!fieldErrors.description}
                  value={form.description}
                  onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))}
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
        {rows.length === 0 ? (
          <EmptyState title="موردی در گالری یافت نشد." />
        ) : (
          <div
            style={{
              display: 'grid',
              gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))',
              gap: 14,
            }}
          >
            {rows.map((row, idx) => (
              <div key={row.id} className="card" style={{ margin: 0, padding: 14 }}>
                <div
                  style={{
                    textAlign: 'center',
                    background: '#f0f2ef',
                    borderRadius: 8,
                    marginBottom: 10,
                    overflow: 'hidden',
                    height: 110,
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    color: 'var(--color-text-muted)',
                  }}
                >
                  {row.media_url || row.cover_image_url ? (
                    <img
                      src={row.media_url || row.cover_image_url}
                      alt={row.title}
                      style={{ width: '100%', height: '100%', objectFit: 'cover' }}
                    />
                  ) : (
                    <Icon name={MEDIA_TYPE_ICONS[row.media_type] || 'file'} size={36} />
                  )}
                </div>
                <div style={{ fontWeight: 700, marginBottom: 4, fontSize: 13.5 }}>{row.title}</div>
                <div style={{ fontSize: 11.5, color: 'var(--color-text-muted)', marginBottom: 6 }}>
                  {MEDIA_TYPE_LABELS[row.media_type] || row.media_type}
                </div>
                {row.description ? (
                  <div
                    style={{
                      fontSize: 12,
                      color: 'var(--color-text-muted)',
                      marginBottom: 8,
                      overflow: 'hidden',
                      textOverflow: 'ellipsis',
                      display: '-webkit-box',
                      WebkitLineClamp: 2,
                      WebkitBoxOrient: 'vertical',
                    }}
                  >
                    {row.description}
                  </div>
                ) : null}
                {row.media_type === 'external_video' && row.external_url ? (
                  <a
                    href={row.external_url}
                    target="_blank"
                    rel="noreferrer"
                    style={{ fontSize: 11.5, display: 'block', marginBottom: 8 }}
                  >
                    مشاهده لینک
                  </a>
                ) : null}
                <div style={{ marginBottom: 8 }}>
                  <StatusBadge status={row.status} />
                </div>
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                  {canManage ? (
                    <>
                      <button
                        type="button"
                        className="btn btn-outline btn-sm"
                        disabled={idx === 0 || reordering}
                        onClick={() => moveRow(idx, -1)}
                      >
                        ▲
                      </button>
                      <button
                        type="button"
                        className="btn btn-outline btn-sm"
                        disabled={idx === rows.length - 1 || reordering}
                        onClick={() => moveRow(idx, 1)}
                      >
                        ▼
                      </button>
                      {row.deleted_at ? (
                        <button type="button" className="btn btn-outline btn-sm" onClick={() => handleRestore(row)}>
                          بازیابی
                        </button>
                      ) : (
                        <button type="button" className="btn btn-danger btn-sm" onClick={() => setDeleteTarget(row)}>
                          حذف
                        </button>
                      )}
                    </>
                  ) : null}
                </div>
              </div>
            ))}
          </div>
        )}
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف مورد گالری"
        message={`آیا از حذف «${deleteTarget?.title || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
