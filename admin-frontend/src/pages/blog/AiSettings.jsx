import { useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import LoadingSpinner from '../../components/LoadingSpinner'
import SearchableSelect from '../../components/SearchableSelect'

const EMPTY_FORM = {
  api_key: '',
  base_url: '',
  text_model: '',
  image_model: '',
  max_tokens: '',
  temperature: '',
  default_language: 'fa',
  timeout_seconds: '',
  retry_count: '',
  auto_publish: false,
  default_images_per_article: '',
  system_prompt: '',
  article_prompt_template: '',
  seo_prompt_template: '',
  image_prompt_template: '',
}

export default function AiSettings() {
  const [form, setForm] = useState(EMPTY_FORM)
  const [maskedApiKey, setMaskedApiKey] = useState('')
  const [apiKeyTouched, setApiKeyTouched] = useState(false)
  const [loading, setLoading] = useState(true)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

  const load = () => {
    setLoading(true)
    setError('')
    api
      .get('/ai-settings')
      .then((res) => {
        const s = res.data || {}
        setMaskedApiKey(s.api_key || '')
        setApiKeyTouched(false)
        setForm({
          api_key: '',
          base_url: s.base_url || '',
          text_model: s.text_model || '',
          image_model: s.image_model || '',
          max_tokens: s.max_tokens ?? '',
          temperature: s.temperature ?? '',
          default_language: s.default_language || 'fa',
          timeout_seconds: s.timeout_seconds ?? '',
          retry_count: s.retry_count ?? '',
          auto_publish: !!Number(s.auto_publish),
          default_images_per_article: s.default_images_per_article ?? '',
          system_prompt: s.system_prompt || '',
          article_prompt_template: s.article_prompt_template || '',
          seo_prompt_template: s.seo_prompt_template || '',
          image_prompt_template: s.image_prompt_template || '',
        })
      })
      .catch((err) => {
        setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      })
      .finally(() => setLoading(false))
  }

  useEffect(() => {
    load()
  }, [])

  const setField = (key, value) => setForm((f) => ({ ...f, [key]: value }))

  const handleApiKeyChange = (e) => {
    setApiKeyTouched(true)
    setField('api_key', e.target.value)
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    setSuccess('')
    setFieldErrors({})
    setSubmitting(true)
    try {
      const payload = {
        base_url: form.base_url || null,
        text_model: form.text_model || null,
        image_model: form.image_model || null,
        max_tokens: form.max_tokens === '' ? null : Number(form.max_tokens),
        temperature: form.temperature === '' ? null : Number(form.temperature),
        default_language: form.default_language || null,
        timeout_seconds: form.timeout_seconds === '' ? null : Number(form.timeout_seconds),
        retry_count: form.retry_count === '' ? null : Number(form.retry_count),
        auto_publish: form.auto_publish ? 1 : 0,
        default_images_per_article: form.default_images_per_article === '' ? null : Number(form.default_images_per_article),
        system_prompt: form.system_prompt || null,
        article_prompt_template: form.article_prompt_template || null,
        seo_prompt_template: form.seo_prompt_template || null,
        image_prompt_template: form.image_prompt_template || null,
      }
      // Only send api_key if the user actually typed a new, non-empty value —
      // never resend the masked placeholder, that would corrupt the stored key.
      if (apiKeyTouched && form.api_key.trim() !== '') {
        payload.api_key = form.api_key.trim()
      }

      const res = await api.put('/ai-settings', payload)
      setSuccess(res.message || 'تنظیمات با موفقیت ذخیره شد.')
      const s = res.data || {}
      setMaskedApiKey(s.api_key || '')
      setApiKeyTouched(false)
      setField('api_key', '')
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message || 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
        setFieldErrors(err.errors || {})
      } else {
        setError('خطایی رخ داد. لطفا دوباره تلاش کنید.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  if (loading) return <LoadingSpinner />

  return (
    <div>
      <div className="card-header">
        <h2>تنظیمات هوش مصنوعی</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}
      {success ? <div className="alert alert-success">{success}</div> : null}

      <div className="card">
        <form onSubmit={handleSubmit}>
          <div className="form-section">
            <div className="form-section-title">اتصال به سرویس</div>
            <div className="form-grid">
              <FormField
                label="کلید API"
                htmlFor="api_key"
                error={fieldErrors.api_key?.[0]}
                hint={
                  maskedApiKey
                    ? `کلید فعلی: ${maskedApiKey} — برای تغییر کلید API مقدار جدید را وارد کنید؛ در غیر این صورت خالی بگذارید تا کلید فعلی حفظ شود.`
                    : 'برای تغییر کلید API مقدار جدید را وارد کنید؛ در غیر این صورت خالی بگذارید تا کلید فعلی حفظ شود.'
                }
              >
                <TextInput id="api_key" type="password" invalid={!!fieldErrors.api_key} value={form.api_key} onChange={handleApiKeyChange} dir="ltr" autoComplete="new-password" />
              </FormField>

              <FormField label="آدرس پایه (Base URL)" htmlFor="base_url" error={fieldErrors.base_url?.[0]}>
                <TextInput id="base_url" invalid={!!fieldErrors.base_url} value={form.base_url} onChange={(e) => setField('base_url', e.target.value)} dir="ltr" />
              </FormField>

              <FormField label="مدل متن" htmlFor="text_model" error={fieldErrors.text_model?.[0]}>
                <TextInput id="text_model" invalid={!!fieldErrors.text_model} value={form.text_model} onChange={(e) => setField('text_model', e.target.value)} dir="ltr" />
              </FormField>

              <FormField label="مدل تصویر" htmlFor="image_model" error={fieldErrors.image_model?.[0]}>
                <TextInput id="image_model" invalid={!!fieldErrors.image_model} value={form.image_model} onChange={(e) => setField('image_model', e.target.value)} dir="ltr" />
              </FormField>
            </div>
          </div>

          <div className="form-section">
            <div className="form-section-title">پارامترهای تولید</div>
            <div className="form-grid">
              <FormField label="حداکثر توکن" htmlFor="max_tokens" error={fieldErrors.max_tokens?.[0]}>
                <TextInput id="max_tokens" type="number" min={1} invalid={!!fieldErrors.max_tokens} value={form.max_tokens} onChange={(e) => setField('max_tokens', e.target.value)} />
              </FormField>

              <FormField label="دما (Temperature)" htmlFor="temperature" error={fieldErrors.temperature?.[0]} hint="بین ۰ تا ۲">
                <TextInput
                  id="temperature"
                  type="number"
                  min={0}
                  max={2}
                  step={0.1}
                  invalid={!!fieldErrors.temperature}
                  value={form.temperature}
                  onChange={(e) => setField('temperature', e.target.value)}
                />
              </FormField>

              <FormField label="زبان پیش‌فرض" htmlFor="default_language" error={fieldErrors.default_language?.[0]}>
                <SearchableSelect
                  id="default_language"
                  invalid={!!fieldErrors.default_language}
                  value={form.default_language}
                  onChange={(v) => setField('default_language', v)}
                  placeholder="انتخاب کنید"
                  options={[
                    { value: 'fa', label: 'فارسی' },
                    { value: 'en', label: 'انگلیسی' },
                    { value: 'ar', label: 'عربی' },
                  ]}
                />
              </FormField>

              <FormField label="زمان انتظار (ثانیه)" htmlFor="timeout_seconds" error={fieldErrors.timeout_seconds?.[0]}>
                <TextInput
                  id="timeout_seconds"
                  type="number"
                  min={1}
                  invalid={!!fieldErrors.timeout_seconds}
                  value={form.timeout_seconds}
                  onChange={(e) => setField('timeout_seconds', e.target.value)}
                />
              </FormField>

              <FormField label="تعداد تلاش مجدد" htmlFor="retry_count" error={fieldErrors.retry_count?.[0]}>
                <TextInput
                  id="retry_count"
                  type="number"
                  min={0}
                  max={10}
                  invalid={!!fieldErrors.retry_count}
                  value={form.retry_count}
                  onChange={(e) => setField('retry_count', e.target.value)}
                />
              </FormField>

              <FormField label="تعداد تصاویر پیش‌فرض هر مقاله" htmlFor="default_images_per_article" error={fieldErrors.default_images_per_article?.[0]}>
                <TextInput
                  id="default_images_per_article"
                  type="number"
                  min={0}
                  max={10}
                  invalid={!!fieldErrors.default_images_per_article}
                  value={form.default_images_per_article}
                  onChange={(e) => setField('default_images_per_article', e.target.value)}
                />
              </FormField>
            </div>

            <label className="checkbox-option">
              <input type="checkbox" checked={form.auto_publish} onChange={(e) => setField('auto_publish', e.target.checked)} />
              انتشار خودکار مقالات تولیدشده
            </label>
          </div>

          <div className="form-section">
            <div className="form-section-title">قالب‌های پرامپت</div>

            <FormField label="پرامپت سیستمی" htmlFor="system_prompt" error={fieldErrors.system_prompt?.[0]}>
              <Textarea id="system_prompt" rows={4} invalid={!!fieldErrors.system_prompt} value={form.system_prompt} onChange={(e) => setField('system_prompt', e.target.value)} />
            </FormField>

            <FormField label="قالب پرامپت مقاله" htmlFor="article_prompt_template" error={fieldErrors.article_prompt_template?.[0]}>
              <Textarea
                id="article_prompt_template"
                rows={5}
                invalid={!!fieldErrors.article_prompt_template}
                value={form.article_prompt_template}
                onChange={(e) => setField('article_prompt_template', e.target.value)}
              />
            </FormField>

            <FormField label="قالب پرامپت سئو" htmlFor="seo_prompt_template" error={fieldErrors.seo_prompt_template?.[0]}>
              <Textarea
                id="seo_prompt_template"
                rows={4}
                invalid={!!fieldErrors.seo_prompt_template}
                value={form.seo_prompt_template}
                onChange={(e) => setField('seo_prompt_template', e.target.value)}
              />
            </FormField>

            <FormField label="قالب پرامپت تصویر" htmlFor="image_prompt_template" error={fieldErrors.image_prompt_template?.[0]}>
              <Textarea
                id="image_prompt_template"
                rows={4}
                invalid={!!fieldErrors.image_prompt_template}
                value={form.image_prompt_template}
                onChange={(e) => setField('image_prompt_template', e.target.value)}
              />
            </FormField>
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting}>
              {submitting ? 'در حال ذخیره...' : 'ذخیره تنظیمات'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
