import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import EmptyState from '../../components/EmptyState'
import LoadingSpinner from '../../components/LoadingSpinner'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import StatusBadge from '../../components/StatusBadge'

const LOCALES = [
  { key: 'fa', label: 'فارسی' },
  { key: 'en', label: 'English' },
  { key: 'ar', label: 'العربية' },
]

function emptyLocaleData() {
  return { title: '', subtitle: '', body: '', button_text: '', button_link: '' }
}

export default function Homepage() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_cms')

  const [rows, setRows] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [reordering, setReordering] = useState(false)

  const [editingId, setEditingId] = useState(null)
  const [activeTab, setActiveTab] = useState('fa')
  const [form, setForm] = useState({ is_enabled: true, settings_json: '', translations: {} })
  const [submitting, setSubmitting] = useState(false)
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const res = await api.get('/homepage-sections')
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

  const openEdit = (row) => {
    setEditingId(row.id)
    setActiveTab('fa')
    setFormError('')
    setFieldErrors({})
    const translations = {}
    LOCALES.forEach(({ key }) => {
      const existing = row.translations?.[key]
      translations[key] = existing
        ? {
            title: existing.title || '',
            subtitle: existing.subtitle || '',
            body: existing.body || '',
            button_text: existing.button_text || '',
            button_link: existing.button_link || '',
          }
        : emptyLocaleData()
    })
    setForm({
      is_enabled: !!row.is_enabled,
      settings_json: row.settings_json ? JSON.stringify(row.settings_json, null, 2) : '',
      translations,
    })
  }

  const closeEdit = () => {
    setEditingId(null)
  }

  const setLocaleField = (locale, field, value) => {
    setForm((f) => ({
      ...f,
      translations: {
        ...f.translations,
        [locale]: { ...(f.translations[locale] || emptyLocaleData()), [field]: value },
      },
    }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})

    let settingsJson
    if (form.settings_json.trim() === '') {
      settingsJson = null
    } else {
      try {
        settingsJson = JSON.parse(form.settings_json)
      } catch {
        setFormError('فرمت JSON تنظیمات نامعتبر است.')
        return
      }
    }

    setSubmitting(true)
    try {
      const payload = {
        is_enabled: form.is_enabled ? 1 : 0,
        settings_json: settingsJson,
        translations: form.translations,
      }
      await api.put(`/homepage-sections/${editingId}`, payload)
      closeEdit()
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

  const moveRow = async (index, direction) => {
    const targetIndex = index + direction
    if (targetIndex < 0 || targetIndex >= rows.length) return
    const nextRows = [...rows]
    const [moved] = nextRows.splice(index, 1)
    nextRows.splice(targetIndex, 0, moved)
    setRows(nextRows)
    setReordering(true)
    try {
      await api.post('/homepage-sections/reorder', { order: nextRows.map((r) => r.id) })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      load()
    } finally {
      setReordering(false)
    }
  }

  const toggleEnabled = async (row) => {
    try {
      await api.put(`/homepage-sections/${row.id}`, { is_enabled: row.is_enabled ? 0 : 1 })
      load()
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    }
  }

  if (loading) return <LoadingSpinner />

  return (
    <div>
      <div className="card-header">
        <h2>بخش‌های صفحه اصلی</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      {editingId ? (
        <div className="card">
          <div className="card-header">
            <h3>ویرایش بخش</h3>
          </div>
          {formError ? <div className="alert alert-danger">{formError}</div> : null}
          <form onSubmit={handleSubmit}>
            <div className="form-section">
              <div className="checkbox-option">
                <input
                  type="checkbox"
                  id="is_enabled"
                  checked={form.is_enabled}
                  onChange={(e) => setForm((f) => ({ ...f, is_enabled: e.target.checked }))}
                />
                <label htmlFor="is_enabled">فعال باشد</label>
              </div>
            </div>

            <div className="form-section">
              <div className="form-section-title">محتوای چندزبانه</div>
              <div className="tabs">
                {LOCALES.map((loc) => (
                  <button
                    key={loc.key}
                    type="button"
                    className={`tab-btn${activeTab === loc.key ? ' active' : ''}`}
                    onClick={() => setActiveTab(loc.key)}
                  >
                    {loc.label}
                  </button>
                ))}
              </div>

              {LOCALES.map((loc) => {
                if (activeTab !== loc.key) return null
                const locale = loc.key
                const data = form.translations[locale] || emptyLocaleData()
                return (
                  <div key={locale} className="form-grid">
                    <FormField label="عنوان" htmlFor={`hp-${locale}-title`}>
                      <TextInput
                        id={`hp-${locale}-title`}
                        value={data.title}
                        onChange={(e) => setLocaleField(locale, 'title', e.target.value)}
                      />
                    </FormField>
                    <FormField label="زیرعنوان" htmlFor={`hp-${locale}-subtitle`}>
                      <TextInput
                        id={`hp-${locale}-subtitle`}
                        value={data.subtitle}
                        onChange={(e) => setLocaleField(locale, 'subtitle', e.target.value)}
                      />
                    </FormField>
                    <FormField label="متن" htmlFor={`hp-${locale}-body`}>
                      <Textarea
                        id={`hp-${locale}-body`}
                        rows={5}
                        value={data.body}
                        onChange={(e) => setLocaleField(locale, 'body', e.target.value)}
                      />
                    </FormField>
                    <FormField label="متن دکمه" htmlFor={`hp-${locale}-button_text`}>
                      <TextInput
                        id={`hp-${locale}-button_text`}
                        value={data.button_text}
                        onChange={(e) => setLocaleField(locale, 'button_text', e.target.value)}
                      />
                    </FormField>
                    <FormField label="لینک دکمه" htmlFor={`hp-${locale}-button_link`}>
                      <TextInput
                        id={`hp-${locale}-button_link`}
                        value={data.button_link}
                        onChange={(e) => setLocaleField(locale, 'button_link', e.target.value)}
                      />
                    </FormField>
                  </div>
                )
              })}
            </div>

            <div className="form-section">
              <div className="form-section-title">تنظیمات پیشرفته (JSON)</div>
              <FormField
                label="settings_json"
                htmlFor="settings_json"
                hint="محتوای این بخش آزاد است؛ در صورت نیاز به شکل JSON وارد کنید. خالی بگذارید اگر لازم نیست."
                error={fieldErrors.settings_json?.[0]}
              >
                <Textarea
                  id="settings_json"
                  rows={6}
                  invalid={!!fieldErrors.settings_json}
                  value={form.settings_json}
                  onChange={(e) => setForm((f) => ({ ...f, settings_json: e.target.value }))}
                  dir="ltr"
                  style={{ textAlign: 'left', fontFamily: 'monospace' }}
                />
              </FormField>
            </div>

            <div className="form-actions">
              <button type="submit" className="btn btn-primary" disabled={submitting}>
                {submitting ? 'در حال ذخیره...' : 'ذخیره'}
              </button>
              <button type="button" className="btn btn-outline" onClick={closeEdit} disabled={submitting}>
                انصراف
              </button>
            </div>
          </form>
        </div>
      ) : null}

      <div className="card">
        {rows.length === 0 ? (
          <EmptyState title="بخشی برای صفحه اصلی یافت نشد." />
        ) : (
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>ترتیب</th>
                  <th>کلید بخش</th>
                  <th>نوع</th>
                  <th>عنوان (فارسی)</th>
                  <th>وضعیت</th>
                  <th>عملیات</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row, idx) => (
                  <tr key={row.id}>
                    <td>
                      <div style={{ display: 'flex', gap: 4 }}>
                        <button
                          type="button"
                          className="btn btn-outline btn-sm"
                          disabled={idx === 0 || reordering || !canManage}
                          onClick={() => moveRow(idx, -1)}
                        >
                          ▲
                        </button>
                        <button
                          type="button"
                          className="btn btn-outline btn-sm"
                          disabled={idx === rows.length - 1 || reordering || !canManage}
                          onClick={() => moveRow(idx, 1)}
                        >
                          ▼
                        </button>
                      </div>
                    </td>
                    <td>{row.key_name || row.id}</td>
                    <td>{row.type || '-'}</td>
                    <td>{row.translations?.fa?.title || '-'}</td>
                    <td>
                      <StatusBadge status={row.is_enabled ? 'active' : 'inactive'} />
                    </td>
                    <td>
                      {canManage ? (
                        <div style={{ display: 'flex', gap: 8 }}>
                          <button type="button" className="btn btn-outline btn-sm" onClick={() => openEdit(row)}>
                            ویرایش
                          </button>
                          <button type="button" className="btn btn-outline btn-sm" onClick={() => toggleEnabled(row)}>
                            {row.is_enabled ? 'غیرفعال کردن' : 'فعال کردن'}
                          </button>
                        </div>
                      ) : (
                        '-'
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  )
}
