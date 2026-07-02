import { useEffect, useState } from 'react'
import api from '../api/client'

let cache = null
let fontsApplied = false

/**
 * تنظیمات سراسری سایت (لوگو/فاویکون/نام/فونت/اعداد فارسی) را یک‌بار می‌خواند،
 * فونت‌های سفارشی را به‌صورت @font-face تزریق و فونت پیش‌فرض پنل را اعمال می‌کند.
 * فقط داخل بخش‌های محافظت‌شده (بعد از ورود) استفاده شود.
 */
export function useSiteSettings() {
  const [settings, setSettings] = useState(cache || {})

  useEffect(() => {
    if (cache) {
      setSettings(cache)
      return
    }
    let mounted = true
    ;(async () => {
      try {
        const [settingsRes, fontsRes] = await Promise.all([
          api.get('/settings'),
          api.get('/fonts').catch(() => ({ data: [] })),
        ])
        const s = settingsRes.data || {}
        cache = s
        if (mounted) setSettings(s)
        applyFavicon(s.org_favicon_url)
        applyFonts(fontsRes.data || [], s)
        setPersianNumeralsFlag(s.persian_numerals !== '0')
      } catch {
        // با مقادیر پیش‌فرض ادامه بده
      }
    })()
    return () => {
      mounted = false
    }
  }, [])

  return {
    logoUrl: settings.org_logo_url || null,
    faviconUrl: settings.org_favicon_url || null,
    siteName: settings.org_site_name || null,
    persianNumerals: settings.persian_numerals !== '0',
  }
}

// --- پرچم سراسری اعداد فارسی (برای helper خارج از React) ---
let persianNumeralsEnabled = true
function setPersianNumeralsFlag(v) {
  persianNumeralsEnabled = v
}
const FA_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹']

/** تبدیل ارقام لاتین به فارسی در صورت فعال بودن تنظیم. برای نمایش اعداد در جدول‌ها/داشبورد. */
export function faNum(value) {
  if (value === null || value === undefined) return value
  if (!persianNumeralsEnabled) return String(value)
  return String(value).replace(/[0-9]/g, (d) => FA_DIGITS[+d])
}

function applyFavicon(url) {
  if (!url) return
  let link = document.querySelector('link[rel="icon"]')
  if (!link) {
    link = document.createElement('link')
    link.rel = 'icon'
    document.head.appendChild(link)
  }
  link.href = url
}

function formatKeyword(fmt) {
  const f = (fmt || '').toLowerCase()
  if (f === 'ttf') return 'truetype'
  if (f === 'otf') return 'opentype'
  return f || 'woff2'
}

function applyFonts(fonts, settings) {
  if (fontsApplied) return
  fontsApplied = true

  let css = ''
  for (const font of fonts) {
    if (!font.url) continue
    css += `@font-face{font-family:'${font.css_family}';src:url('${font.url}') format('${formatKeyword(font.format)}');font-display:swap;}\n`
  }
  const fallback = '"B Nazanin","B Yekan","Vazirmatn","Tahoma","Segoe UI",system-ui,sans-serif'
  const def = settings.font_family_default ? `"${settings.font_family_default}",${fallback}` : fallback
  // پنل ادمین فارسی است؛ فونت فارسی (در صورت تعیین) اولویت دارد
  const fa = settings.font_family_fa ? `"${settings.font_family_fa}",${def}` : def
  css += `:root{--admin-font:${fa};}\nbody{font-family:var(--admin-font);}\n`

  let style = document.getElementById('custom-fonts')
  if (!style) {
    style = document.createElement('style')
    style.id = 'custom-fonts'
    document.head.appendChild(style)
  }
  style.textContent = css
}
