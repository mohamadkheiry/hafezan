import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import DataTable from '../../components/DataTable'
import ConfirmDialog from '../../components/ConfirmDialog'
import StatusBadge from '../../components/StatusBadge'
import EmptyState from '../../components/EmptyState'
import LoadingSpinner from '../../components/LoadingSpinner'
import FormField, { TextInput } from '../../components/FormField'
import SearchableSelect from '../../components/SearchableSelect'
import TranslatableContentForm from '../../components/TranslatableContentForm'
import JalaliDatePicker from '../../components/JalaliDatePicker'
import CoverImageField from '../../components/CoverImageField'
import { toJalaliString } from '../../utils/jalali'

const EMPTY_FORM = {
  slug: '',
  status: 'draft',
  cover_media_id: '',
  cover_url: '',
  event_date: '',
  location: '',
  translations: { fa: { title: '', short_description: '', content: '', meta_title: '', meta_description: '' } },
}

export default function Events() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_cms')

  const [rows, setRows] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)

  const [panelOpen, setPanelOpen] = useState(false)
  const [editingId, setEditingId] = useState(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const [submitting, setSubmitting] = useState(false)
  const [fieldErrors, setFieldErrors] = useState({})
  const [formError, setFormError] = useState('')

  const [deleteTarget, setDeleteTarget] = useState(null)
  const [deleting, setDeleting] = useState(false)

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const params = { page, per_page: 20 }
      if (search) params.search = search
      if (status) params.status = status
      const res = await api.get('/events', params)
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

  const openCreate = () => {
    setEditingId(null)
    setForm(EMPTY_FORM)
    setFieldErrors({})
    setFormError('')
    setPanelOpen(true)
  }

  const openEdit = (row) => {
    setEditingId(row.id)
    setForm({
      slug: row.slug || '',
      status: row.status || 'draft',
      cover_media_id: row.cover_media_id ?? '',
      cover_url: row.cover_url ?? '',
      event_date: row.event_date ? String(row.event_date).slice(0, 10) : '',
      location: row.location || '',
      translations: row.translations || { fa: { title: '', short_description: '', content: '', meta_title: '', meta_description: '' } },
    })
    setFieldErrors({})
    setFormError('')
    setPanelOpen(true)
  }

  const closePanel = () => {
    setPanelOpen(false)
    setEditingId(null)
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})
    setSubmitting(true)
    try {
      const payload = {
        status: form.status,
        translations: form.translations,
        event_date: form.event_date || null,
        location: form.location || null,
      }
      if (form.slug.trim() !== '') payload.slug = form.slug.trim()
      if (form.cover_media_id !== '' && form.cover_media_id !== null) {
        payload.cover_media_id = Number(form.cover_media_id)
      } else {
        payload.cover_media_id = null
      }

      if (editingId) {
        await api.put(`/events/${editingId}`, payload)
      } else {
        await api.post('/events', payload)
      }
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
      await api.delete(`/events/${deleteTarget.id}`)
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
      await api.post(`/events/${row.id}/restore`)
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    }
  }

  const columns = [
    { key: 'title', label: 'عنوان', render: (row) => row.translations?.fa?.title || '-' },
    { key: 'slug', label: 'نامک', render: (row) => row.slug || '-' },
    {
      key: 'event_date',
      label: 'تاریخ رویداد',
      render: (row) => (row.event_date ? toJalaliString(row.event_date) : '-'),
    },
    { key: 'location', label: 'محل برگزاری', render: (row) => row.location || '-' },
    { key: 'status', label: 'وضعیت', render: (row) => <StatusBadge status={row.status} /> },
    {
      key: 'created_at',
      label: 'تاریخ ایجاد',
      render: (row) => (row.created_at ? toJalaliString(row.created_at) : '-'),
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
        <h2>رویدادها</h2>
        {canManage ? (
          <button type="button" className="btn btn-primary" onClick={openCreate}>
            افزودن رویداد
          </button>
        ) : null}
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      {panelOpen ? (
        <div className="card">
          <div className="card-header">
            <h3>{editingId ? 'ویرایش رویداد' : 'افزودن رویداد'}</h3>
          </div>
          {formError ? <div className="alert alert-danger">{formError}</div> : null}
          <form onSubmit={handleSubmit}>
            <div className="form-section">
              <div className="form-section-title">اطلاعات محتوا (چندزبانه)</div>
              <TranslatableContentForm
                value={form.translations}
                onChange={(translations) => setForm((f) => ({ ...f, translations }))}
                errors={fieldErrors}
              />
            </div>

            <div className="form-section">
              <div className="form-section-title">اطلاعات عمومی</div>
              <div className="form-grid">
                <FormField
                  label="نامک (Slug)"
                  htmlFor="slug"
                  hint="خالی بگذارید تا خودکار تولید شود"
                  error={fieldErrors.slug?.[0]}
                >
                  <TextInput
                    id="slug"
                    invalid={!!fieldErrors.slug}
                    value={form.slug}
                    onChange={(e) => setForm((f) => ({ ...f, slug: e.target.value }))}
                  />
                </FormField>

                <FormField label="وضعیت" htmlFor="status" error={fieldErrors.status?.[0]}>
                  <SearchableSelect
                    id="status"
                    invalid={!!fieldErrors.status}
                    value={form.status}
                    onChange={(v) => setForm((f) => ({ ...f, status: v }))}
                    options={[
                      { value: 'draft', label: 'پیش‌نویس' },
                      { value: 'published', label: 'منتشرشده' },
                    ]}
                  />
                </FormField>

                <FormField label="تاریخ رویداد" htmlFor="event_date" error={fieldErrors.event_date?.[0]}>
                  <JalaliDatePicker
                    id="event_date"
                    value={form.event_date}
                    onChange={(gregorianStr) => setForm((f) => ({ ...f, event_date: gregorianStr }))}
                    invalid={!!fieldErrors.event_date}
                  />
                </FormField>

                <FormField label="محل برگزاری" htmlFor="location" error={fieldErrors.location?.[0]}>
                  <TextInput
                    id="location"
                    invalid={!!fieldErrors.location}
                    value={form.location}
                    onChange={(e) => setForm((f) => ({ ...f, location: e.target.value }))}
                  />
                </FormField>

                <CoverImageField
                  label="تصویر کاور رویداد"
                  mediaId={form.cover_media_id}
                  url={form.cover_url}
                  error={fieldErrors.cover_media_id?.[0]}
                  onChange={(id, url) => setForm((f) => ({ ...f, cover_media_id: id ?? '', cover_url: url ?? '' }))}
                />
              </div>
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
        <form className="table-toolbar" onSubmit={handleSearchSubmit}>
          <input
            className="form-control"
            placeholder="جستجو بر اساس عنوان..."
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
              { value: 'draft', label: 'پیش‌نویس' },
              { value: 'published', label: 'منتشرشده' },
            ]}
          />
          <button type="submit" className="btn btn-outline">
            جستجو
          </button>
        </form>

        {loading ? (
          <LoadingSpinner />
        ) : rows.length === 0 ? (
          <EmptyState title="رویدادی یافت نشد." />
        ) : (
          <DataTable
            columns={columns}
            rows={rows}
            loading={loading}
            meta={meta}
            onPageChange={setPage}
            emptyTitle="رویدادی یافت نشد."
          />
        )}
      </div>

      <ConfirmDialog
        open={!!deleteTarget}
        title="حذف رویداد"
        message={`آیا از حذف رویداد «${deleteTarget?.translations?.fa?.title || ''}» اطمینان دارید؟`}
        confirmLabel="حذف"
        danger
        loading={deleting}
        onConfirm={handleDelete}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  )
}
