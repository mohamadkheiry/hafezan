import { useRef, useState } from 'react'

/**
 * A simple file upload field usable inside multipart/form-data forms.
 * Calls onChange(file) with the raw File object (or null).
 */
export default function FileUploadField({
  id,
  label,
  accept,
  required,
  hint,
  error,
  onChange,
  existingUrl,
  existingLabel = 'فایل فعلی',
}) {
  const inputRef = useRef(null)
  const [fileName, setFileName] = useState('')

  const handleFiles = (files) => {
    const file = files && files[0] ? files[0] : null
    setFileName(file ? file.name : '')
    onChange?.(file)
  }

  return (
    <div className="form-field">
      {label ? (
        <label htmlFor={id}>
          {label} {required ? <span style={{ color: 'var(--color-danger)' }}>*</span> : null}
        </label>
      ) : null}
      <div
        className="file-drop"
        onClick={() => inputRef.current?.click()}
        onDragOver={(e) => e.preventDefault()}
        onDrop={(e) => {
          e.preventDefault()
          handleFiles(e.dataTransfer.files)
        }}
      >
        {fileName ? (
          <span>فایل انتخاب‌شده: {fileName}</span>
        ) : existingUrl ? (
          <span>
            {existingLabel}:{' '}
            <a href={existingUrl} target="_blank" rel="noreferrer" onClick={(e) => e.stopPropagation()}>
              مشاهده / پخش
            </a>{' '}
            — برای تغییر کلیک کنید
          </span>
        ) : (
          <span>برای انتخاب فایل کلیک کنید یا فایل را اینجا رها کنید</span>
        )}
      </div>
      <input
        ref={inputRef}
        id={id}
        type="file"
        accept={accept}
        style={{ display: 'none' }}
        onChange={(e) => handleFiles(e.target.files)}
      />
      {hint && !error ? <span className="hint">{hint}</span> : null}
      {error ? <span className="field-error">{error}</span> : null}
    </div>
  )
}
