import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import LoadingSpinner from '../../components/LoadingSpinner'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import FileUploadField from '../../components/FileUploadField'

// Authoritative key list per backend SettingController.php comment block.
// Other/custom keys are also accepted by the backend but not shown here unless present in the loaded data.
const KNOWN_FIELDS = [
  { key: 'org_phone', label: 'تلفن تشکل', type: 'text' },
  { key: 'org_email', label: 'ایمیل تشکل', type: 'text' },
  { key: 'org_address', label: 'آدرس تشکل', type: 'textarea' },
  { key: 'social_instagram', label: 'آدرس اینستاگرام', type: 'text' },
  { key: 'social_telegram', label: 'آدرس تلگرام', type: 'text' },
  { key: 'footer_text', label: 'متن پاورقی (Footer)', type: 'textarea' },
  { key: 'contact_map_embed', label: 'کد جاسازی نقشه (Map Embed)', type: 'textarea' },
]

export default function SiteSettings() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_settings')

  const [values, setValues] = useState({})
  const [extraKeys, setExtraKeys] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)
  const [successMessage, setSuccessMessage] = useState('')
  const [uploading, setUploading] = useState({ logo: false, favicon: false })
  const [uploadError, setUploadError] = useState('')

  const load = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const res = await api.get('/settings')
      const data = res.data || {}
      const knownKeys = new Set([
        ...KNOWN_FIELDS.map((f) => f.key),
        'org_logo_media_id',
        'org_logo_url',
        'org_favicon_media_id',
        'org_favicon_url',
        'persian_numerals',
        'captcha_enabled',
        'font_family_default',
        'font_family_fa',
        'font_family_en',
        'font_family_ar',
      ])
      setExtraKeys(Object.keys(data).filter((k) => !knownKeys.has(k)))
      setValues(data)
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load()
  }, [load])

  const setField = (key, value) => {
    setValues((v) => ({ ...v, [key]: value }))
  }

  const handleLogoUpload = async (file, idKey, urlKey, uploadKey) => {
    if (!file) return
    setUploadError('')
    setUploading((u) => ({ ...u, [uploadKey]: true }))
    try {
      const fd = new FormData()
      fd.append('file', file)
      // سرور بر اساس purpose، تصویر را متناسب با قاب هدر (لوگو) یا مربع (فاویکون) خودکار تغییر اندازه می‌دهد
      fd.append('purpose', uploadKey === 'favicon' ? 'favicon' : 'logo')
      const res = await api.post('/media/upload', fd)
      setField(idKey, res.data.id)
      setField(urlKey, res.data.url)
      // ذخیره فوری تا لوگو/فاویکون بدون نیاز به زدن دکمه «ذخیره تنظیمات» جدا اعمال شود
      await api.put('/settings', { [idKey]: res.data.id })
      setSuccessMessage('فایل با موفقیت بارگذاری و ذخیره شد.')
    } catch (err) {
      setUploadError(err instanceof ApiError ? err.message : 'بارگذاری فایل ناموفق بود.')
    } finally {
      setUploading((u) => ({ ...u, [uploadKey]: false }))
    }
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})
    setSuccessMessage('')
    setSubmitting(true)
    try {
      // org_*_url مقادیر محاسبه‌شده هستند (از روی media_id ساخته می‌شوند)، نباید مستقیم ذخیره شوند
      const { org_logo_url, org_favicon_url, ...toSave } = values
      const res = await api.put('/settings', toSave)
      setSuccessMessage(res.message || 'تنظیمات به‌روزرسانی شد.')
      if (res.data) setValues(res.data)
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

  if (loading) return <LoadingSpinner />

  return (
    <div>
      <div className="card-header">
        <h2>تنظیمات سایت</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}
      {successMessage ? <div className="alert alert-success">{successMessage}</div> : null}
      {formError ? <div className="alert alert-danger">{formError}</div> : null}

      <div className="card">
        <h3 style={{ marginTop: 0 }}>لوگو و فاویکون</h3>
        <p className="hint">
          این لوگو در پنل مدیریت و در سربرگ سایت عمومی نمایش داده می‌شود. اگر جای دیگری نیاز به لوگوی متفاوت
          داشتید، از طریق پشتیبانی فنی می‌توانید تنظیم اختصاصی آن را اضافه کنید.
        </p>
        {uploadError ? <div className="alert alert-danger">{uploadError}</div> : null}
        <div className="form-grid" style={{ marginBottom: 20 }}>
          <FileUploadField
            id="org_logo"
            label={uploading.logo ? 'در حال بارگذاری لوگو...' : 'لوگوی تشکل'}
            accept="image/png,image/jpeg,image/webp"
            existingUrl={values.org_logo_url}
            existingLabel="لوگوی فعلی"
            onChange={(file) => handleLogoUpload(file, 'org_logo_media_id', 'org_logo_url', 'logo')}
          />
          <FileUploadField
            id="org_favicon"
            label={uploading.favicon ? 'در حال بارگذاری فاویکون...' : 'فاویکون (Favicon)'}
            accept="image/png,image/webp"
            existingUrl={values.org_favicon_url}
            existingLabel="فاویکون فعلی"
            onChange={(file) => handleLogoUpload(file, 'org_favicon_media_id', 'org_favicon_url', 'favicon')}
          />
        </div>

        <form onSubmit={handleSubmit}>
          <div className="form-grid">
            {KNOWN_FIELDS.map((f) => (
              <FormField key={f.key} label={f.label} htmlFor={f.key} hint={f.hint} error={fieldErrors[f.key]?.[0]}>
                {f.type === 'textarea' ? (
                  <Textarea
                    id={f.key}
                    rows={3}
                    invalid={!!fieldErrors[f.key]}
                    value={values[f.key] ?? ''}
                    onChange={(e) => setField(f.key, e.target.value)}
                  />
                ) : (
                  <TextInput
                    id={f.key}
                    type={f.type === 'number' ? 'number' : 'text'}
                    invalid={!!fieldErrors[f.key]}
                    value={values[f.key] ?? ''}
                    onChange={(e) => setField(f.key, e.target.value)}
                  />
                )}
              </FormField>
            ))}

            {extraKeys.map((key) => (
              <FormField key={key} label={key} htmlFor={key} hint="کلید سفارشی موجود در دیتابیس">
                <TextInput
                  id={key}
                  invalid={!!fieldErrors[key]}
                  value={values[key] ?? ''}
                  onChange={(e) => setField(key, e.target.value)}
                />
              </FormField>
            ))}
          </div>

          <div className="card" style={{ marginTop: 8 }}>
            <h3 style={{ marginTop: 0 }}>تنظیمات نمایش و امنیت</h3>
            <label className="switch-row">
              <input
                type="checkbox"
                checked={(values.persian_numerals ?? '1') !== '0'}
                onChange={(e) => setField('persian_numerals', e.target.checked ? '1' : '0')}
              />
              <span>نمایش اعداد به‌صورت فارسی (۱۲۳ به‌جای 123) در پنل و سایت</span>
            </label>
            <label className="switch-row">
              <input
                type="checkbox"
                checked={(values.captcha_enabled ?? '1') !== '0'}
                onChange={(e) => setField('captcha_enabled', e.target.checked ? '1' : '0')}
              />
              <span>فعال بودن کد امنیتی (کپچا) در صفحات ورود و ثبت‌نام</span>
            </label>
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting || !canManage}>
              {submitting ? 'در حال ذخیره...' : 'ذخیره تنظیمات'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
