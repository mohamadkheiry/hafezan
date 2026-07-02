import { useEffect, useMemo, useRef, useState } from 'react'
import {
  JALALI_MONTH_NAMES,
  JALALI_WEEKDAY_NAMES,
  jalaliDaysInMonth,
  jalaliToGregorianString,
  jalaliWeekday,
  jalaliToGregorian,
  toJalaliString,
  todayJalali,
  pad2,
} from '../utils/jalali'

/**
 * A minimal self-contained Jalali (Shamsi) date picker.
 * value/onChange work in Gregorian YYYY-MM-DD (the format the backend expects),
 * while the UI displays and lets the user pick Jalali dates.
 */
export default function JalaliDatePicker({ id, value, onChange, invalid, placeholder = 'مثلا ۱۴۰۳/۰۴/۱۵', disabled }) {
  const [open, setOpen] = useState(false)
  const [text, setText] = useState(value ? toJalaliString(value) : '')
  const wrapRef = useRef(null)

  const initialView = useMemo(() => {
    if (value) {
      const parts = toJalaliString(value).split('/')
      if (parts.length === 3) return { jy: Number(parts[0]), jm: Number(parts[1]) }
    }
    const t = todayJalali()
    return { jy: t.jy, jm: t.jm }
  }, [value])

  const [view, setView] = useState(initialView)

  useEffect(() => {
    setText(value ? toJalaliString(value) : '')
  }, [value])

  useEffect(() => {
    function handleClickOutside(e) {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) {
        setOpen(false)
      }
    }
    document.addEventListener('mousedown', handleClickOutside)
    return () => document.removeEventListener('mousedown', handleClickOutside)
  }, [])

  const daysInMonth = jalaliDaysInMonth(view.jy, view.jm)
  const firstWeekday = jalaliWeekday(...Object.values(jalaliToGregorian(view.jy, view.jm, 1)))

  const selectedJalali = value ? toJalaliString(value) : ''

  const goPrevMonth = () => {
    setView((v) => (v.jm === 1 ? { jy: v.jy - 1, jm: 12 } : { jy: v.jy, jm: v.jm - 1 }))
  }
  const goNextMonth = () => {
    setView((v) => (v.jm === 12 ? { jy: v.jy + 1, jm: 1 } : { jy: v.jy, jm: v.jm + 1 }))
  }

  const pickDay = (jd) => {
    const jalaliStr = `${view.jy}/${pad2(view.jm)}/${pad2(jd)}`
    const gregorian = jalaliToGregorianString(jalaliStr)
    setText(jalaliStr)
    onChange?.(gregorian)
    setOpen(false)
  }

  const handleTextChange = (e) => {
    const v = e.target.value
    setText(v)
    // Accept full YYYY/MM/DD typed manually.
    if (/^\d{4}\/\d{1,2}\/\d{1,2}$/.test(v.trim())) {
      const gregorian = jalaliToGregorianString(v.trim())
      if (gregorian) onChange?.(gregorian)
    } else if (v.trim() === '') {
      onChange?.('')
    }
  }

  const pickToday = () => {
    const t = todayJalali()
    setView({ jy: t.jy, jm: t.jm })
    pickDay(t.jd)
  }

  const cells = []
  for (let i = 0; i < firstWeekday; i += 1) cells.push(null)
  for (let d = 1; d <= daysInMonth; d += 1) cells.push(d)

  return (
    <div className="dropdown" ref={wrapRef} style={{ position: 'relative' }}>
      <input
        id={id}
        type="text"
        className={`form-control${invalid ? ' invalid' : ''}`}
        placeholder={placeholder}
        value={text}
        disabled={disabled}
        onChange={handleTextChange}
        onFocus={() => !disabled && setOpen(true)}
        autoComplete="off"
        dir="ltr"
        style={{ textAlign: 'right' }}
      />
      {open && !disabled ? (
        <div className="dropdown-menu" style={{ padding: 12, width: 260 }}>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 }}>
            <button type="button" className="btn btn-outline btn-sm" onClick={goNextMonth}>
              »
            </button>
            <strong style={{ fontSize: 13 }}>
              {JALALI_MONTH_NAMES[view.jm - 1]} {view.jy}
            </strong>
            <button type="button" className="btn btn-outline btn-sm" onClick={goPrevMonth}>
              «
            </button>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 2, textAlign: 'center', fontSize: 11.5 }}>
            {JALALI_WEEKDAY_NAMES.map((w) => (
              <div key={w} style={{ color: 'var(--color-text-muted)', fontWeight: 700, padding: 4 }}>
                {w}
              </div>
            ))}
            {cells.map((d, idx) => {
              const isSelected = d && `${view.jy}/${pad2(view.jm)}/${pad2(d)}` === selectedJalali
              return (
                <button
                  type="button"
                  key={idx}
                  disabled={!d}
                  onClick={() => d && pickDay(d)}
                  style={{
                    padding: '6px 0',
                    border: 'none',
                    borderRadius: 6,
                    background: isSelected ? 'var(--color-primary)' : 'transparent',
                    color: isSelected ? '#fff' : d ? 'var(--color-text)' : 'transparent',
                    cursor: d ? 'pointer' : 'default',
                    fontSize: 12.5,
                  }}
                >
                  {d || ''}
                </button>
              )
            })}
          </div>
          <div style={{ marginTop: 8, textAlign: 'center' }}>
            <button type="button" className="btn btn-accent btn-sm" onClick={pickToday}>
              امروز
            </button>
          </div>
        </div>
      ) : null}
    </div>
  )
}
