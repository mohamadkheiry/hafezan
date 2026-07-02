import { useRef, useState } from 'react'
import {
  BarChart,
  Bar,
  LineChart,
  Line,
  PieChart,
  Pie,
  Cell,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
  ResponsiveContainer,
} from 'recharts'
import api, { ApiError, downloadBlob } from '../api/client'
import DataTable from '../components/DataTable'
import Icon from '../components/Icon'

const CHART_COLORS = ['#12543e', '#d4af37', '#c0392b', '#1d5f8a', '#8a8a8a', '#6b3fa0']

function ReportChart({ chartType, chart }) {
  if (!chart || !chart.labels || chart.labels.length === 0) return null
  const data = chart.labels.map((label, i) => {
    const row = { name: label }
    chart.series.forEach((s) => {
      row[s.name] = s.data[i]
    })
    return row
  })

  if (chartType === 'pie') {
    const seriesName = chart.series[0]?.name || 'مقدار'
    return (
      <ResponsiveContainer width="100%" height={280}>
        <PieChart>
          <Pie data={data} dataKey={seriesName} nameKey="name" innerRadius={55} outerRadius={95} paddingAngle={2}>
            {data.map((entry, i) => (
              <Cell key={entry.name} fill={CHART_COLORS[i % CHART_COLORS.length]} />
            ))}
          </Pie>
          <Tooltip />
          <Legend />
        </PieChart>
      </ResponsiveContainer>
    )
  }

  if (chartType === 'line') {
    return (
      <ResponsiveContainer width="100%" height={280}>
        <LineChart data={data}>
          <CartesianGrid strokeDasharray="3 3" vertical={false} />
          <XAxis dataKey="name" />
          <YAxis allowDecimals={false} />
          <Tooltip />
          <Legend />
          {chart.series.map((s, i) => (
            <Line key={s.name} type="monotone" dataKey={s.name} stroke={CHART_COLORS[i % CHART_COLORS.length]} strokeWidth={2.5} connectNulls />
          ))}
        </LineChart>
      </ResponsiveContainer>
    )
  }

  // default: bar
  return (
    <ResponsiveContainer width="100%" height={280}>
      <BarChart data={data}>
        <CartesianGrid strokeDasharray="3 3" vertical={false} />
        <XAxis dataKey="name" />
        <YAxis allowDecimals={false} />
        <Tooltip />
        <Legend />
        {chart.series.map((s, i) => (
          <Bar key={s.name} dataKey={s.name} fill={CHART_COLORS[i % CHART_COLORS.length]} radius={[6, 6, 0, 0]} />
        ))}
      </BarChart>
    </ResponsiveContainer>
  )
}

function ReportMessage({ msg, onExport, exporting }) {
  const hasReport = !!msg.report_type
  const columns = (msg.columns || []).map((label, i) => ({ key: String(i), label }))
  const rows = (msg.rows || []).map((r) => Object.fromEntries(r.map((v, i) => [String(i), v])))

  return (
    <div className="chat-bubble chat-bubble-assistant">
      <p style={{ margin: hasReport ? '0 0 12px' : 0 }}>{msg.reply_text}</p>
      {hasReport ? (
        <div className="chat-report-box">
          <div className="chat-report-title">
            <Icon name="chart" size={16} /> {msg.title}
          </div>
          <ReportChart chartType={msg.chart_type} chart={msg.chart} />
          <div style={{ marginTop: 12 }}>
            <DataTable columns={columns} rows={rows} emptyTitle="داده‌ای یافت نشد." />
          </div>
          <div style={{ marginTop: 10 }}>
            <button className="btn btn-outline btn-sm" disabled={exporting} onClick={() => onExport(msg)}>
              <Icon name="download" size={14} /> {exporting ? 'در حال تهیه فایل...' : 'خروجی اکسل'}
            </button>
          </div>
        </div>
      ) : null}
    </div>
  )
}

export default function AiChatReports() {
  const [messages, setMessages] = useState([
    {
      role: 'assistant',
      reply_text:
        'سلام! من گزارش‌گیر هوشمند تشکل هستم. می‌توانید درباره وضعیت کاربران، روند گزارش‌های هفتگی، مقایسه شعبه‌ها، حضور و غیاب، توزیع نمرات، رشد کاربران یا آمار بلاگ/هوش مصنوعی از من بپرسید.',
    },
  ])
  const [input, setInput] = useState('')
  const [sending, setSending] = useState(false)
  const [error, setError] = useState('')
  const [exportingIndex, setExportingIndex] = useState(null)
  const scrollRef = useRef(null)

  const scrollToBottom = () => {
    setTimeout(() => {
      scrollRef.current?.scrollTo({ top: scrollRef.current.scrollHeight, behavior: 'smooth' })
    }, 50)
  }

  const handleSend = async (e) => {
    e.preventDefault()
    const question = input.trim()
    if (!question || sending) return
    setError('')
    setInput('')
    const history = messages
      .filter((m) => m.role === 'user' || m.reply_text)
      .map((m) => ({ role: m.role, content: m.role === 'user' ? m.content : m.reply_text }))

    setMessages((prev) => [...prev, { role: 'user', content: question }])
    setSending(true)
    scrollToBottom()
    try {
      const res = await api.post('/ai/chat', { message: question, history })
      setMessages((prev) => [...prev, { role: 'assistant', ...res.data }])
    } catch (err) {
      const message = err instanceof ApiError ? err.message : 'ارتباط با سرویس هوش مصنوعی ناموفق بود.'
      setMessages((prev) => [...prev, { role: 'assistant', reply_text: message }])
      setError(message)
    } finally {
      setSending(false)
      scrollToBottom()
    }
  }

  const handleExport = async (msg, index) => {
    setExportingIndex(index)
    try {
      const blob = await api.downloadPost('/ai/chat/export', {
        report_type: msg.report_type,
        filters: msg.filters_used || {},
      })
      downloadBlob(blob, 'gozaresh-hooshmand.xlsx')
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'دریافت فایل اکسل ناموفق بود.')
    } finally {
      setExportingIndex(null)
    }
  }

  return (
    <div className="ai-chat-page">
      <div className="card-header">
        <h2>گزارش‌گیر هوشمند</h2>
      </div>
      {error ? <div className="alert alert-danger">{error}</div> : null}

      <div className="chat-window card" ref={scrollRef}>
        {messages.map((m, i) =>
          m.role === 'user' ? (
            <div key={i} className="chat-bubble chat-bubble-user">
              {m.content}
            </div>
          ) : (
            <ReportMessage key={i} msg={m} onExport={(msg) => handleExport(msg, i)} exporting={exportingIndex === i} />
          )
        )}
        {sending ? <div className="chat-bubble chat-bubble-assistant chat-typing">در حال تحلیل و آماده‌سازی گزارش...</div> : null}
      </div>

      <form className="chat-input-row" onSubmit={handleSend}>
        <input
          type="text"
          className="chat-input"
          placeholder="مثلا: روند رشد کاربران در ۶ ماه اخیر چطور بوده؟"
          value={input}
          onChange={(e) => setInput(e.target.value)}
          disabled={sending}
        />
        <button type="submit" className="btn btn-primary" disabled={sending || !input.trim()}>
          <Icon name="send" size={16} />
        </button>
      </form>
    </div>
  )
}
