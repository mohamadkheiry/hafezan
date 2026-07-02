import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import api, { ApiError } from '../../api/client'
import FormField, { TextInput, Textarea } from '../../components/FormField'
import LoadingSpinner from '../../components/LoadingSpinner'
import CoverImageField from '../../components/CoverImageField'
import SearchableSelect from '../../components/SearchableSelect'

const LOCALES = [
  { key: 'fa', label: 'فارسی' },
  { key: 'en', label: 'انگلیسی' },
  { key: 'ar', label: 'عربی' },
]

const EMPTY_TR = { title: '', excerpt: '', content: '', meta_title: '', meta_description: '' }

function emptyForm() {
  return {
    category_id: '',
    status: 'draft',
    canonical_url: '',
    cover_media_id: '',
    cover_url: '',
    tag_ids: [],
    translations: { fa: { ...EMPTY_TR }, en: { ...EMPTY_TR }, ar: { ...EMPTY_TR } },
  }
}

export default function BlogArticleForm() {
  const { id } = useParams()
  const isEdit = !!id
  const navigate = useNavigate()

  const [categories, setCategories] = useState([])
  const [tags, setTags] = useState([])
  const [activeLocale, setActiveLocale] = useState('fa')
  const [form, setForm] = useState(emptyForm())
  const [loading, setLoading] = useState(isEdit)
  const [submitting, setSubmitting] = useState(false)
  const [error, setError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})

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

  useEffect(() => {
    if (!isEdit) return
    let mounted = true
    setLoading(true)
    api
      .get(`/blog-articles/${id}`)
      .then((res) => {
        if (!mounted) return
        const a = res.data || {}
        const translations = { fa: { ...EMPTY_TR }, en: { ...EMPTY_TR }, ar: { ...EMPTY_TR } }
        Object.keys(translations).forEach((loc) => {
          if (a.translations && a.translations[loc]) {
            translations[loc] = { ...EMPTY_TR, ...a.translations[loc] }
          }
        })
        setForm({
          category_id: a.category_id || '',
          status: a.status || 'draft',
          canonical_url: a.canonical_url || '',
          cover_media_id: a.cover_media_id || '',
          cover_url: a.cover_url || '',
          tag_ids: (a.tags || []).map((t) => t.id),
          translations,
        })
      })
      .catch((err) => {
        if (!mounted) return
        setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
      })
      .finally(() => {
        if (mounted) setLoading(false)
      })
    return () => {
      mounted = false
    }
  }, [id, isEdit])

  const setTrField = (locale, key, value) => {
    setForm((f) => ({
      ...f,
      translations: { ...f.translations, [locale]: { ...f.translations[locale], [key]: value } },
    }))
  }

  const toggleTag = (tagId) => {
    setForm((f) => {
      const has = f.tag_ids.includes(tagId)
      return { ...f, tag_ids: has ? f.tag_ids.filter((t) => t !== tagId) : [...f.tag_ids, tagId] }
    })
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setError('')
    setFieldErrors({})

    if (!form.translations.fa.title.trim()) {
      setFieldErrors({ translations: ['عنوان فارسی الزامی است.'] })
      setActiveLocale('fa')
      return
    }

    const translations = {}
    LOCALES.forEach(({ key }) => {
      const tr = form.translations[key]
      if (tr.title && tr.title.trim()) translations[key] = tr
    })

    setSubmitting(true)
    try {
      const payload = {
        category_id: form.category_id || null,
        status: form.status,
        canonical_url: form.canonical_url || null,
        cover_media_id: form.cover_media_id || null,
        tag_ids: form.tag_ids,
        translations,
      }
      if (isEdit) {
        await api.put(`/blog-articles/${id}`, payload)
      } else {
        await api.post('/blog-articles', payload)
      }
      navigate('/blog/articles')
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
        <h2>{isEdit ? 'ویرایش مقاله' : 'افزودن مقاله'}</h2>
      </div>

      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="card">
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
                <FormField
                  label="عنوان"
                  htmlFor={`title-${loc.key}`}
                  required={loc.key === 'fa'}
                  error={loc.key === 'fa' ? fieldErrors.translations?.[0] : null}
                >
                  <TextInput id={`title-${loc.key}`} value={form.translations[loc.key].title} onChange={(e) => setTrField(loc.key, 'title', e.target.value)} />
                </FormField>
                <FormField label="عنوان متا (SEO)" htmlFor={`meta_title-${loc.key}`}>
                  <TextInput
                    id={`meta_title-${loc.key}`}
                    value={form.translations[loc.key].meta_title}
                    onChange={(e) => setTrField(loc.key, 'meta_title', e.target.value)}
                  />
                </FormField>
              </div>

              <FormField label="چکیده" htmlFor={`excerpt-${loc.key}`}>
                <Textarea id={`excerpt-${loc.key}`} rows={2} value={form.translations[loc.key].excerpt} onChange={(e) => setTrField(loc.key, 'excerpt', e.target.value)} />
              </FormField>

              <FormField label="محتوا" htmlFor={`content-${loc.key}`}>
                <Textarea id={`content-${loc.key}`} rows={12} value={form.translations[loc.key].content} onChange={(e) => setTrField(loc.key, 'content', e.target.value)} />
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

          <div className="form-section">
            <div className="form-section-title">تنظیمات مقاله</div>
            <div className="form-grid">
              <FormField label="دسته‌بندی" htmlFor="category_id" error={fieldErrors.category_id?.[0]}>
                <SearchableSelect
                  id="category_id"
                  value={form.category_id}
                  onChange={(v) => setForm((f) => ({ ...f, category_id: v }))}
                  emptyLabel="بدون دسته‌بندی"
                  options={categories.map((c) => ({ value: c.id, label: c.translations?.fa?.name || `#${c.id}` }))}
                />
              </FormField>

              <FormField label="وضعیت" htmlFor="status" error={fieldErrors.status?.[0]}>
                <SearchableSelect
                  id="status"
                  value={form.status}
                  onChange={(v) => setForm((f) => ({ ...f, status: v }))}
                  placeholder="انتخاب کنید"
                  options={[
                    { value: 'draft', label: 'پیش‌نویس' },
                    { value: 'scheduled', label: 'زمان‌بندی‌شده' },
                    { value: 'published', label: 'منتشرشده' },
                    { value: 'needs_review', label: 'نیازمند بازبینی' },
                  ]}
                />
              </FormField>

              <FormField label="آدرس Canonical" htmlFor="canonical_url" error={fieldErrors.canonical_url?.[0]}>
                <TextInput id="canonical_url" value={form.canonical_url} onChange={(e) => setForm((f) => ({ ...f, canonical_url: e.target.value }))} dir="ltr" />
              </FormField>
            </div>

            <CoverImageField
              label="تصویر کاور مقاله"
              mediaId={form.cover_media_id}
              url={form.cover_url}
              error={fieldErrors.cover_media_id?.[0]}
              onChange={(id, url) => setForm((f) => ({ ...f, cover_media_id: id ?? '', cover_url: url ?? '' }))}
            />

            <FormField label="برچسب‌ها">
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 12 }}>
                {tags.map((t) => (
                  <label key={t.id} className="checkbox-option">
                    <input type="checkbox" checked={form.tag_ids.includes(t.id)} onChange={() => toggleTag(t.id)} />
                    {t.translations?.fa?.name || `#${t.id}`}
                  </label>
                ))}
                {tags.length === 0 ? <span style={{ color: 'var(--color-text-muted)', fontSize: 13 }}>برچسبی موجود نیست.</span> : null}
              </div>
            </FormField>
          </div>

          <div className="form-actions">
            <button type="submit" className="btn btn-primary" disabled={submitting}>
              {submitting ? 'در حال ذخیره...' : 'ذخیره'}
            </button>
            <button type="button" className="btn btn-outline" onClick={() => navigate('/blog/articles')} disabled={submitting}>
              انصراف
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
