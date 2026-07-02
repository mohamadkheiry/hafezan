import { useEffect, useMemo, useRef, useState } from 'react'
import Icon from './Icon'

/**
 * جایگزین قابل‌جستجوی <select> بومی. برای فهرست‌های کوتاه هم قابل استفاده است
 * (اگر options.length کمتر از searchThreshold باشد، فیلد جستجو مخفی می‌شود تا
 * برای گزینه‌های ثابت کوچک مثل جنسیت/وضعیت، شلوغ به نظر نرسد).
 *
 * @param {Array<{value:string|number, label:string}>} options
 * @param {string|number} value
 * @param {(value:string|number|'') => void} onChange
 */
export default function SearchableSelect({
  id,
  options = [],
  value,
  onChange,
  placeholder = 'انتخاب کنید...',
  emptyLabel,
  invalid,
  disabled,
  searchThreshold = 7,
  noResultsText = 'موردی یافت نشد.',
}) {
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [highlighted, setHighlighted] = useState(0)
  const wrapRef = useRef(null)
  const inputRef = useRef(null)

  const allOptions = useMemo(() => {
    return emptyLabel !== undefined ? [{ value: '', label: emptyLabel }, ...options] : options
  }, [options, emptyLabel])

  const selected = useMemo(
    () => allOptions.find((o) => String(o.value) === String(value)) || null,
    [allOptions, value]
  )

  const filtered = useMemo(() => {
    if (!query.trim()) return allOptions
    const q = query.trim().toLowerCase()
    return allOptions.filter((o) => String(o.label).toLowerCase().includes(q))
  }, [allOptions, query])

  const showSearch = allOptions.length > searchThreshold

  useEffect(() => {
    if (!open) return
    function handleClickOutside(e) {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) {
        setOpen(false)
        setQuery('')
      }
    }
    document.addEventListener('mousedown', handleClickOutside)
    return () => document.removeEventListener('mousedown', handleClickOutside)
  }, [open])

  useEffect(() => {
    if (open && showSearch) {
      setTimeout(() => inputRef.current?.focus(), 0)
    }
    if (open) setHighlighted(0)
  }, [open, showSearch])

  const commit = (opt) => {
    onChange?.(opt.value)
    setOpen(false)
    setQuery('')
  }

  const handleKeyDown = (e) => {
    if (!open && (e.key === 'ArrowDown' || e.key === 'Enter')) {
      e.preventDefault()
      setOpen(true)
      return
    }
    if (!open) return
    if (e.key === 'ArrowDown') {
      e.preventDefault()
      setHighlighted((h) => Math.min(h + 1, filtered.length - 1))
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      setHighlighted((h) => Math.max(h - 1, 0))
    } else if (e.key === 'Enter') {
      e.preventDefault()
      if (filtered[highlighted]) commit(filtered[highlighted])
    } else if (e.key === 'Escape') {
      setOpen(false)
      setQuery('')
    }
  }

  return (
    <div className="searchable-select" ref={wrapRef} onKeyDown={handleKeyDown}>
      <button
        type="button"
        id={id}
        className={`form-control searchable-select-trigger${invalid ? ' invalid' : ''}`}
        disabled={disabled}
        onClick={() => setOpen((o) => !o)}
        aria-haspopup="listbox"
        aria-expanded={open}
      >
        <span className={selected ? '' : 'placeholder-text'}>{selected ? selected.label : placeholder}</span>
        <Icon name="chevronDown" size={14} />
      </button>

      {open ? (
        <div className="dropdown-menu searchable-select-menu">
          {showSearch ? (
            <div className="searchable-select-search">
              <input
                ref={inputRef}
                type="text"
                className="form-control"
                placeholder="جستجو..."
                value={query}
                onChange={(e) => {
                  setQuery(e.target.value)
                  setHighlighted(0)
                }}
              />
            </div>
          ) : null}
          <div className="searchable-select-options" role="listbox">
            {filtered.length === 0 ? (
              <div className="dropdown-item searchable-select-empty">{noResultsText}</div>
            ) : (
              filtered.map((opt, i) => (
                <div
                  key={String(opt.value)}
                  role="option"
                  aria-selected={String(opt.value) === String(value)}
                  className={`dropdown-item searchable-select-option${i === highlighted ? ' is-highlighted' : ''}${
                    String(opt.value) === String(value) ? ' is-selected' : ''
                  }`}
                  onMouseEnter={() => setHighlighted(i)}
                  onClick={() => commit(opt)}
                >
                  {opt.label}
                </div>
              ))
            )}
          </div>
        </div>
      ) : null}
    </div>
  )
}
