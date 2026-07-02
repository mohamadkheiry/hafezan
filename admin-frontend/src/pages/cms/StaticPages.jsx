import { useCallback, useEffect, useState } from 'react'
import api, { ApiError } from '../../api/client'
import { useAuth } from '../../context/AuthContext'
import LoadingSpinner from '../../components/LoadingSpinner'
import TranslatableContentForm from '../../components/TranslatableContentForm'

const PAGES = [
  { slug: 'about', label: 'درباره ما' },
  { slug: 'contact', label: 'تماس با ما' },
]

const EMPTY_TRANSLATIONS = {
  fa: { title: '', short_description: '', content: '', meta_title: '', meta_description: '' },
}

export default function StaticPages() {
  const { hasPermission } = useAuth()
  const canManage = hasPermission('manage_cms')

  const [activeSlug, setActiveSlug] = useState('about')
  const [loading, setLoading] = useState(true)
  const [translations, setTranslations] = useState(EMPTY_TRANSLATIONS)
  const [error, setError] = useState('')
  const [formError, setFormError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitting, setSubmitting] = useState(false)
  const [successMessage, setSuccessMessage] = useState('')

  const load = useCallback(async (slug) => {
    setLoading(true)
    setError('')
    setFormError('')
    setSuccessMessage('')
    setFieldErrors({})
    try {
      const res = await api.get(`/pages/${slug}`)
      const tr = res.data?.translations || {}
      setTranslations({
        fa: {
          title: tr.fa?.title || '',
          content: tr.fa?.content || '',
          short_description: '',
          meta_title: tr.fa?.meta_title || '',
          meta_description: tr.fa?.meta_description || '',
        },
        en: tr.en
          ? {
              title: tr.en.title || '',
              content: tr.en.content || '',
              short_description: '',
              meta_title: tr.en.meta_title || '',
              meta_description: tr.en.meta_description || '',
            }
          : undefined,
        ar: tr.ar
          ? {
              title: tr.ar.title || '',
              content: tr.ar.content || '',
              short_description: '',
              meta_title: tr.ar.meta_title || '',
              meta_description: tr.ar.meta_description || '',
            }
          : undefined,
      })
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'خطایی رخ داد. لطفا دوباره تلاش کنید.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    load(activeSlug)
  }, [activeSlug, load])

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setFieldErrors({})
    setSuccessMessage('')
    setSubmitting(true)
    try {
      // short_description is not part of static_page_translations; strip it before sending.
      const payloadTranslations = {}
      Object.entries(translations).forEach(([locale, data]) => {
        if (!data) return
        payloadTranslations[locale] = {
          title: data.title,
          content: data.content,
          meta_title: data.meta_title,
          meta_description: data.meta_description,
        }
      })
      const res = await api.put(`/pages/${activeSlug}`, { translations: payloadTranslations })
      setSuccessMessage(res.message || 'صفحه به‌روزرسانی شد.')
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
        <h2>صفحات ثابت</h2>
      </div>

      <div className="card">
        <div className="tabs">
          {PAGES.map((p) => (
            <button
              key={p.slug}
              type="button"
              className={`tab-btn${activeSlug === p.slug ? ' active' : ''}`}
              onClick={() => setActiveSlug(p.slug)}
            >
              {p.label}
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
            <TranslatableContentForm
              value={translations}
              onChange={setTranslations}
              errors={fieldErrors}
            />
            <div className="form-actions">
              <button type="submit" className="btn btn-primary" disabled={submitting || !canManage}>
                {submitting ? 'در حال ذخیره...' : 'ذخیره'}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}
