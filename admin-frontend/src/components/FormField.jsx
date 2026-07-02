export default function FormField({ label, htmlFor, error, hint, required, children }) {
  return (
    <div className="form-field">
      {label ? (
        <label htmlFor={htmlFor}>
          {label} {required ? <span style={{ color: 'var(--color-danger)' }}>*</span> : null}
        </label>
      ) : null}
      {children}
      {hint && !error ? <span className="hint">{hint}</span> : null}
      {error ? <span className="field-error">{error}</span> : null}
    </div>
  )
}

export function TextInput({ id, invalid, ...props }) {
  return <input id={id} className={`form-control${invalid ? ' invalid' : ''}`} {...props} />
}

export function Select({ id, invalid, children, ...props }) {
  return (
    <select id={id} className={`form-control${invalid ? ' invalid' : ''}`} {...props}>
      {children}
    </select>
  )
}

export function Textarea({ id, invalid, ...props }) {
  return <textarea id={id} className={`form-control${invalid ? ' invalid' : ''}`} {...props} />
}
