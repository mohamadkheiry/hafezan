import { useState } from 'react'
import FormField, { TextInput, Textarea } from './FormField'

const LOCALES = [
  { key: 'fa', label: 'فارسی', required: true },
  { key: 'en', label: 'English', required: false },
  { key: 'ar', label: 'العربية', required: false },
]

const EMPTY_LOCALE = {
  title: '',
  short_description: '',
  content: '',
  meta_title: '',
  meta_description: '',
}

/**
 * Shared translatable-content editor for News/Announcements/Events/StaticPages.
 * value: { fa: {title, short_description, content, meta_title, meta_description}, en?: {...}, ar?: {...} }
 * onChange(nextTranslationsObject)
 * errors: flat error object, possibly with keys like "translations.fa.title"
 */
export default function TranslatableContentForm({ value, onChange, errors = {} }) {
  const [activeTab, setActiveTab] = useState('fa')

  const getLocaleValue = (locale, field) => value?.[locale]?.[field] ?? ''

  const setLocaleField = (locale, field, fieldValue) => {
    const nextLocaleData = { ...(value?.[locale] || EMPTY_LOCALE), [field]: fieldValue }
    onChange({ ...value, [locale]: nextLocaleData })
  }

  // Pragmatic error lookup: match exact "translations.<locale>.<field>" key first,
  // then fall back to any error key ending with ".<field>" for the active locale.
  const findError = (locale, field) => {
    const exactKey = `translations.${locale}.${field}`
    if (errors[exactKey]?.[0]) return errors[exactKey][0]
    const fallbackKey = Object.keys(errors).find(
      (k) => k.includes(`.${locale}.`) && k.endsWith(`.${field}`)
    )
    if (fallbackKey) return errors[fallbackKey]?.[0]
    // Generic fallback: any error key ending with ".field" when on fa tab (backend may not namespace by locale).
    if (locale === 'fa') {
      const genericKey = Object.keys(errors).find((k) => k.endsWith(`.${field}`) && !k.includes('.en.') && !k.includes('.ar.'))
      if (genericKey) return errors[genericKey]?.[0]
    }
    return undefined
  }

  return (
    <div>
      <div className="tabs">
        {LOCALES.map((loc) => (
          <button
            key={loc.key}
            type="button"
            className={`tab-btn${activeTab === loc.key ? ' active' : ''}`}
            onClick={() => setActiveTab(loc.key)}
          >
            {loc.label}
            {loc.required ? ' *' : ''}
          </button>
        ))}
      </div>

      {LOCALES.map((loc) => {
        if (activeTab !== loc.key) return null
        const locale = loc.key
        return (
          <div key={locale} className="form-grid">
            <FormField
              label="عنوان"
              htmlFor={`tr-${locale}-title`}
              required={loc.required}
              error={findError(locale, 'title')}
            >
              <TextInput
                id={`tr-${locale}-title`}
                invalid={!!findError(locale, 'title')}
                value={getLocaleValue(locale, 'title')}
                onChange={(e) => setLocaleField(locale, 'title', e.target.value)}
                required={loc.required}
              />
            </FormField>

            <FormField
              label="توضیح کوتاه"
              htmlFor={`tr-${locale}-short_description`}
              error={findError(locale, 'short_description')}
            >
              <Textarea
                id={`tr-${locale}-short_description`}
                rows={2}
                invalid={!!findError(locale, 'short_description')}
                value={getLocaleValue(locale, 'short_description')}
                onChange={(e) => setLocaleField(locale, 'short_description', e.target.value)}
              />
            </FormField>

            <FormField
              label="متن کامل"
              htmlFor={`tr-${locale}-content`}
              error={findError(locale, 'content')}
            >
              <Textarea
                id={`tr-${locale}-content`}
                rows={8}
                invalid={!!findError(locale, 'content')}
                value={getLocaleValue(locale, 'content')}
                onChange={(e) => setLocaleField(locale, 'content', e.target.value)}
              />
            </FormField>

            <FormField
              label="عنوان متا (SEO)"
              htmlFor={`tr-${locale}-meta_title`}
              error={findError(locale, 'meta_title')}
            >
              <TextInput
                id={`tr-${locale}-meta_title`}
                invalid={!!findError(locale, 'meta_title')}
                value={getLocaleValue(locale, 'meta_title')}
                onChange={(e) => setLocaleField(locale, 'meta_title', e.target.value)}
              />
            </FormField>

            <FormField
              label="توضیحات متا (SEO)"
              htmlFor={`tr-${locale}-meta_description`}
              error={findError(locale, 'meta_description')}
            >
              <Textarea
                id={`tr-${locale}-meta_description`}
                rows={2}
                invalid={!!findError(locale, 'meta_description')}
                value={getLocaleValue(locale, 'meta_description')}
                onChange={(e) => setLocaleField(locale, 'meta_description', e.target.value)}
              />
            </FormField>
          </div>
        )
      })}
    </div>
  )
}
