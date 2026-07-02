// Minimal, self-contained Gregorian <-> Jalali (Shamsi) conversion utilities.
// Algorithm based on the well-known public-domain jalaali conversion routines.

const breaks = [
  -61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192,
  2262, 2324, 2394, 2456, 3178,
]

function div(a, b) {
  return Math.trunc(a / b)
}

function jalCal(jy) {
  const bl = breaks.length
  const gy = jy + 621
  let leapJ = -14
  let jp = breaks[0]
  if (jy < jp || jy >= breaks[bl - 1]) {
    throw new Error('سال شمسی خارج از محدوده پشتیبانی‌شده است.')
  }
  let jump = 0
  for (let i = 1; i < bl; i += 1) {
    const jm = breaks[i]
    jump = jm - jp
    if (jy < jm) break
    leapJ = leapJ + div(jump, 33) * 8 + div(jump % 33, 4)
    jp = jm
  }
  let n = jy - jp
  leapJ = leapJ + div(n, 33) * 8 + div((n % 33) + 3, 4)
  if ((jump % 33) === 4 && jump - n === 4) leapJ += 1
  const leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150
  const march = 20 + leapJ - leapG
  if (jump - n < 6) n = n - jump + div(jump + 4, 33) * 33
  let leap = ((((n + 1) % 33) - 1) % 4)
  if (leap === -1) leap = 4
  return { leap, march }
}

const jDaysInMonth = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29]

// JS Date-based Julian day computation (robust, no magic constants).
function toJulianDay(gy, gm, gd) {
  const a = Math.floor((14 - gm) / 12)
  const y = gy + 4800 - a
  const m = gm + 12 * a - 3
  return (
    gd +
    Math.floor((153 * m + 2) / 5) +
    365 * y +
    Math.floor(y / 4) -
    Math.floor(y / 100) +
    Math.floor(y / 400) -
    32045
  )
}

function fromJulianDay(jdn) {
  let a = jdn + 32044
  const b = Math.floor((4 * a + 3) / 146097)
  const c = a - Math.floor((146097 * b) / 4)
  const d = Math.floor((4 * c + 3) / 1461)
  const e = c - Math.floor((1461 * d) / 4)
  const m = Math.floor((5 * e + 2) / 153)
  const day = e - Math.floor((153 * m + 2) / 5) + 1
  const month = m + 3 - 12 * Math.floor(m / 10)
  const year = 100 * b + d - 4800 + Math.floor(m / 10)
  return { gy: year, gm: month, gd: day }
}

export function gregorianToJalali(gy, gm, gd) {
  const jdn = toJulianDay(gy, gm, gd)
  return jdnToJalali(jdn)
}

// Cumulative day counts per month, accounting for the leap year's 30-day Esfand.
function jalaliMonthLengths(jy) {
  const { leap } = jalCal(jy)
  const lengths = jDaysInMonth.slice()
  lengths[11] = leap ? 30 : 29
  return lengths
}

export function jalaliToGregorian(jy, jm, jd) {
  const { march } = jalCal(jy)
  let days = (jm - 1) * 31
  if (jm > 6) {
    days = 6 * 31 + (jm - 7) * 30
  }
  days += jd - 1
  const gy = jy + 621
  const jdn = toJulianDay(gy, 3, march) + days
  const { gy: rgy, gm: rgm, gd: rgd } = fromJulianDay(jdn)
  return { gy: rgy, gm: rgm, gd: rgd }
}

function jdnToJalali(jdn) {
  // Find gregorian date for jdn, then bisect for jalali year using jalCal.
  const { gy: gyGuess } = fromJulianDay(jdn)
  let jy = gyGuess - 621
  // adjust until correct using jalCal.march
  for (let attempt = 0; attempt < 3; attempt += 1) {
    const { march } = jalCal(jy)
    const farvardin1 = toJulianDay(jy + 621, 3, march)
    if (jdn < farvardin1) {
      jy -= 1
    } else {
      const { march: nextMarch } = jalCal(jy + 1)
      const nextFarvardin1 = toJulianDay(jy + 622, 3, nextMarch)
      if (jdn >= nextFarvardin1) {
        jy += 1
      } else {
        break
      }
    }
  }
  const { march } = jalCal(jy)
  const farvardin1 = toJulianDay(jy + 621, 3, march)
  let dayOfYear = jdn - farvardin1
  const lengths = jalaliMonthLengths(jy)
  let jm = 0
  while (jm < 12 && dayOfYear >= lengths[jm]) {
    dayOfYear -= lengths[jm]
    jm += 1
  }
  return { jy, jm: jm + 1, jd: dayOfYear + 1 }
}

export function todayJalali() {
  const now = new Date()
  return gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate())
}

export function jalaliDaysInMonth(jy, jm) {
  const lengths = jalaliMonthLengths(jy)
  return lengths[jm - 1]
}

export function pad2(n) {
  return String(n).padStart(2, '0')
}

/** Formats a Gregorian YYYY-MM-DD (or Date) string into Jalali YYYY/MM/DD. */
export function toJalaliString(gregorianDate) {
  if (!gregorianDate) return ''
  let gy, gm, gd
  if (gregorianDate instanceof Date) {
    gy = gregorianDate.getFullYear()
    gm = gregorianDate.getMonth() + 1
    gd = gregorianDate.getDate()
  } else {
    const parts = String(gregorianDate).slice(0, 10).split('-')
    if (parts.length !== 3) return ''
    ;[gy, gm, gd] = parts.map(Number)
  }
  if (!gy || !gm || !gd) return ''
  const { jy, jm, jd } = gregorianToJalali(gy, gm, gd)
  return `${jy}/${pad2(jm)}/${pad2(jd)}`
}

/** Parses a Jalali YYYY/MM/DD string into a Gregorian YYYY-MM-DD string. */
export function jalaliToGregorianString(jalaliStr) {
  if (!jalaliStr) return ''
  const parts = String(jalaliStr).trim().split('/')
  if (parts.length !== 3) return ''
  const [jy, jm, jd] = parts.map(Number)
  if (!jy || !jm || !jd) return ''
  const { gy, gm, gd } = jalaliToGregorian(jy, jm, jd)
  return `${gy}-${pad2(gm)}-${pad2(gd)}`
}

export const JALALI_MONTH_NAMES = [
  'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
  'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند',
]

export const JALALI_WEEKDAY_NAMES = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج']

/** 0 = Saturday ... 6 = Friday, matching Iranian week start. */
export function jalaliWeekday(gy, gm, gd) {
  const jsDay = new Date(gy, gm - 1, gd).getDay() // 0 = Sunday
  return (jsDay + 1) % 7
}
