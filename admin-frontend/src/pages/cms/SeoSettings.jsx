import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import LoadingSpinner from '../../components/LoadingSpinner'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import CoverImageField from '../../components/CoverImageField'

const SCOPES = [
  { key: 'global', label: 'عمومی (Global)' },
  { key: 'homepage', label: 'صفحه اصلی' },
  { key: 'blog_default', label: 'پیش‌فرض بلاگ' },
]

const EMPTY_FORM = {
  meta_title_template: '',
  meta_description: '',
  og_image_media_id: '',
  og_image_url: '',
  robots_txt: '',
  sitemap_enabled: true,
}

export default function SeoSettings() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_settings')

  const [activeScope, setActiveScope] = useState('global')
  const [form, setForm] = useState(EMPTY_FORM)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)
  const [successMessage, setSuccessMessage] = useState('')

  const load = useCallback(async (scope) => {
    setLoading(true)
    setError('')
    setFormError('')
    setSuccessMessage('')
    setFieldErrors({})
    try {
      const res = await api.get(`/seo-settings/${scope}`)
      const d = res.data || {}
      setForm({
        meta_title_template: d.meta_title_template || '',
        meta_description: d.meta_description || '',
        og_image_media_id: d.og_image_media_id ?? '',
        og_image_url: d.og_image_url ?? '',
        robots_txt: d.robots_txt || '',
        sitemap_enabled: d.sitemap_enabled === undefined || d.sitemap_enabled === null ? true : !!Number(d.sitemap_enabled),
      })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load(activeScope)
  }, [activeScope, load])

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})
    setSuccessMessage('')
    setSubmitting(true)
    try {
      const payload = {
        meta_title_template: form.meta_title_template || null,
        meta_description: form.meta_description || null,
        og_image_media_id: form.og_image_media_id !== '' ? Number(form.og_image_media_id) : null,
        robots_txt: form.robots_txt || null,
        sitemap_enabled: form.sitemap_enabled ? 1 : 0,
      }
      const res = await api.put(`/seo-settings/${activeScope}`, payload)
      setSuccessMessage(res.message || 'تنظیمات سئو به‌روزرسانی شد.')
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

  return (
    <div>
      <div className="card-header">
        <h2>تنظیمات سئو (SEO)</h2>
      </div>

      <div className="card">
        <div className="tabs">
          {SCOPES.map((s) => (
            <button
              key={s.key}
              type="button"
              className={`tab-btn${activeScope === s.key ? ' active' : ''}`}
              onClick={() => setActiveScope(s.key)}
            >
              {s.label}
            </button>
          ))}
        </div>

        {error ? <div className="alert alert-danger">{error}</div> : null}
        {successMessage ? <div className="alert alert-success">{successMessage}</div> : null}
        {formError ? <div className="alert alert-danger">{formError}</div> : null}

        {loading ? (
          <LoadingSpinner />
        ) : (
          <form onSubmit={handleSubmit}>
            <div className="form-grid">
              <FormField
                label="الگوی عنوان متا (Meta Title Template)"
                htmlFor="meta_title_template"
                hint="مثال: %s | تشکل قرآنی حافظان صادق"
                error={fieldErrors.meta_title_template?.[0]}
              >
                <TextInput
                  id="meta_title_template"
                  invalid={!!fieldErrors.meta_title_template}
                  value={form.meta_title_template}
                  onChange={(e) => setForm((f) => ({ ...f, meta_title_template: e.target.value }))}
                />
              </FormField>

              <FormField
                label="توضیحات متا (Meta Description)"
                htmlFor="meta_description"
                error={fieldErrors.meta_description?.[0]}
              >
                <Textarea
                  id="meta_description"
                  rows={3}
                  invalid={!!fieldErrors.meta_description}
                  value={form.meta_description}
                  onChange={(e) => setForm((f) => ({ ...f, meta_description: e.target.value }))}
                />
              </FormField>

              <CoverImageField
                label="تصویر Open Graph (OG)"
                url={form.og_image_url}
                error={fieldErrors.og_image_media_id?.[0]}
                onChange={(id, url) => setForm((f) => ({ ...f, og_image_media_id: id ?? '', og_image_url: url ?? '' }))}
              />

              <FormField label="robots.txt" htmlFor="robots_txt" error={fieldErrors.robots_txt?.[0]}>
                <Textarea
                  id="robots_txt"
                  rows={6}
                  invalid={!!fieldErrors.robots_txt}
                  value={form.robots_txt}
                  onChange={(e) => setForm((f) => ({ ...f, robots_txt: e.target.value }))}
                  dir="ltr"
                  style={{ textAlign: 'left', fontFamily: 'monospace' }}
                />
              </FormField>

              <FormField label="نقشه سایت (Sitemap)" htmlFor="sitemap_enabled">
                <label className="checkbox-option">
                  <input
                    type="checkbox"
                    id="sitemap_enabled"
                    checked={form.sitemap_enabled}
                    onChange={(e) => setForm((f) => ({ ...f, sitemap_enabled: e.target.checked }))}
                  />
                  فعال باشد
                </label>
              </FormField>
            </div>

            <div className="form-actions">
              <button type="submit" className="btn btn-primary" disabled={submitting || !canManage}>
                {submitting ? 'در حال ذخیره...' : 'ذخیره تنظیمات'}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}
