import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import {
  BarChart,
  Bar,
  LineChart,
  Line,
  AreaChart,
  Area,
  PieChart,
  Pie,
  Cell,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
  Legend,
} from 'recharts'
import api, { ApiError } from '../api/client'
import { useAuth } from '../context/AuthContext'
import LoadingSpinner from '../components/LoadingSpinner'
import EmptyState from '../components/EmptyState'
import StatusBadge from '../components/StatusBadge'
import DataTable from '../components/DataTable'
import Icon from '../components/Icon'
import { roleLabel } from '../constants/roles'

const DONUT_COLORS = ['#d4af37', '#12543e', '#c0392b', '#8a8a8a']

function KpiCard({ icon, label, value, gradient, action }) {
  return (
    <div className="kpi-card" style={{ background: gradient }}>
      <div className="kpi-icon">
        <Icon name={icon} size={22} />
      </div>
      <div className="kpi-value">{value}</div>
      <div className="kpi-label">{label}</div>
      {action}
    </div>
  )
}

const STATUS_LABELS = {
  pending: 'در انتظار تایید',
  approved: 'تایید شده',
  rejected: 'رد شده',
  inactive: 'غیرفعال',
}

const ATTENDANCE_LABELS = {
  present: 'حاضر',
  excused_absence: 'غیبت موجه',
  unexcused_absence: 'غیبت غیرموجه',
}

export default function Dashboard() {
  const { activeRoleSlug } = useAuth()
  const navigate = useNavigate()
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    let mounted = true
    ;(async () => {
      setLoading(true)
      setError('')
      try {
        const res = await api.get('/dashboard')
        if (mounted) setData(res.data)
      } catch (err) {
        if (!mounted) return
        if (err instanceof ApiError) {
          setError(`خطا در بارگذاری اطلاعات داشبورد${err.message ? `: ${err.message}` : ''}`)
        } else {
          setError('خطا در بارگذاری اطلاعات داشبورد')
        }
      } finally {
        if (mounted) setLoading(false)
      }
    })()
    return () => {
      mounted = false
    }
  }, [activeRoleSlug])

  if (loading) return <LoadingSpinner label="در حال بارگذاری داشبورد..." />
  if (error) return <div className="alert alert-danger">{error}</div>
  if (!data) return <EmptyState title="اطلاعاتی برای نمایش وجود ندارد." />

  const role = data.role || activeRoleSlug

  if (role === 'quran_learner') return <LearnerDashboard data={data} />
  if (role === 'teacher') return <TeacherDashboard data={data} />
  if (role === 'branch_manager') return <BranchManagerDashboard data={data} navigate={navigate} />
  if (role === 'organization_manager') return <OrganizationManagerDashboard data={data} navigate={navigate} />

  return <EmptyState title="داشبورد برای این نقش تعریف نشده است." />
}

function LearnerDashboard({ data }) {
  const attendanceChartData = Object.keys(ATTENDANCE_LABELS).map((key) => ({
    name: ATTENDANCE_LABELS[key],
    count: data.attendance_summary?.[key] || 0,
  }))

  const columns = [
    { key: 'report_date_jalali', label: 'تاریخ', render: (r) => r.report_date_jalali || '-' },
    {
      key: 'attendance_status',
      label: 'حضور و غیاب',
      render: (r) => <StatusBadge status={r.attendance_status} label={r.attendance_status_label} />,
    },
    { key: 'memorized_pages', label: 'صفحات حفظ‌شده', render: (r) => r.memorized_pages ?? '-' },
    { key: 'score', label: 'نمره', render: (r) => (r.score !== null && r.score !== undefined ? r.score : '-') },
  ]

  return (
    <div>
      <h2 style={{ marginBottom: 16 }}>داشبورد قرآن‌آموز</h2>

      <div className="stats-grid">
        <div className="stat-card">
          <div className="stat-label">میانگین نمره</div>
          <div className="stat-value">{data.average_score ?? '-'}</div>
        </div>
        <div className="stat-card accent">
          <div className="stat-label">مجموع صفحات حفظ‌شده</div>
          <div className="stat-value">{data.total_memorized_pages ?? 0}</div>
        </div>
        <div className="stat-card">
          <div className="stat-label">آخرین صفحه حفظ‌شده</div>
          <div className="stat-value" style={{ fontSize: 18 }}>{data.latest_last_memorized_page || '-'}</div>
        </div>
        <div className="stat-card accent">
          <div className="stat-label">مربی</div>
          <div className="stat-value" style={{ fontSize: 16 }}>{data.teacher?.name || 'تخصیص نیافته'}</div>
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>وضعیت حضور و غیاب</h3>
        </div>
        <ResponsiveContainer width="100%" height={280}>
          <BarChart data={attendanceChartData}>
            <CartesianGrid strokeDasharray="3 3" />
            <XAxis dataKey="name" />
            <YAxis allowDecimals={false} />
            <Tooltip />
            <Bar dataKey="count" name="تعداد" fill="var(--color-primary)" />
          </BarChart>
        </ResponsiveContainer>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>گزارش‌های اخیر</h3>
        </div>
        <DataTable columns={columns} rows={data.recent_reports || []} emptyTitle="گزارشی ثبت نشده است." />
      </div>
    </div>
  )
}

function TeacherDashboard({ data }) {
  const monthCompareData = [
    { name: 'ماه گذشته', pages: data.memorized_pages_last_month || 0 },
    { name: 'ماه جاری', pages: data.memorized_pages_this_month || 0 },
  ]

  const columns = [
    { key: 'report_date_jalali', label: 'تاریخ', render: (r) => r.report_date_jalali || '-' },
    { key: 'memorized_pages', label: 'صفحات حفظ‌شده', render: (r) => r.memorized_pages ?? '-' },
    { key: 'score', label: 'نمره', render: (r) => (r.score !== null && r.score !== undefined ? r.score : '-') },
  ]

  const selfDev = data.self_development_totals || {}

  return (
    <div>
      <h2 style={{ marginBottom: 16 }}>داشبورد مربی</h2>

      <div className="stats-grid">
        <div className="stat-card">
          <div className="stat-label">تعداد قرآن‌آموزان تخصیص‌یافته</div>
          <div className="stat-value">{data.assigned_learners_count ?? 0}</div>
        </div>
        <div className="stat-card accent">
          <div className="stat-label">میانگین نمره</div>
          <div className="stat-value">{data.average_score ?? '-'}</div>
        </div>
        <div className="stat-card">
          <div className="stat-label">صفحات حفظ‌شده این ماه</div>
          <div className="stat-value">{data.memorized_pages_this_month ?? 0}</div>
        </div>
        <div className="stat-card accent">
          <div className="stat-label">صفحات حفظ‌شده ماه گذشته</div>
          <div className="stat-value">{data.memorized_pages_last_month ?? 0}</div>
        </div>
      </div>

      <div className="stats-grid">
        <div className="stat-card">
          <div className="stat-label">تعداد فایل صوتی تفسیر</div>
          <div className="stat-value">{selfDev.tafsir_audio_count ?? 0}</div>
        </div>
        <div className="stat-card">
          <div className="stat-label">تعداد فایل صوتی نهج‌البلاغه</div>
          <div className="stat-value">{selfDev.nahj_audio_count ?? 0}</div>
        </div>
        <div className="stat-card">
          <div className="stat-label">تعداد فایل صوتی معراج</div>
          <div className="stat-value">{selfDev.meraj_audio_count ?? 0}</div>
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>مقایسه صفحات حفظ‌شده</h3>
        </div>
        <ResponsiveContainer width="100%" height={280}>
          <BarChart data={monthCompareData}>
            <CartesianGrid strokeDasharray="3 3" />
            <XAxis dataKey="name" />
            <YAxis allowDecimals={false} />
            <Tooltip />
            <Bar dataKey="pages" name="صفحات" fill="var(--color-primary)" />
          </BarChart>
        </ResponsiveContainer>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>گزارش‌های اخیر</h3>
        </div>
        <DataTable columns={columns} rows={data.recent_reports || []} emptyTitle="گزارشی ثبت نشده است." />
      </div>
    </div>
  )
}

function BranchManagerDashboard({ data, navigate }) {
  const usersByStatus = data.users_by_status || {}
  const statusChartData = Object.keys(STATUS_LABELS).map((key) => ({
    name: STATUS_LABELS[key],
    count: usersByStatus[key] || 0,
  }))

  const usersByRole = data.users_by_role || {}
  const roleChartData = Object.keys(usersByRole).map((slug) => ({
    name: roleLabel(slug),
    count: usersByRole[slug],
  }))

  return (
    <div>
      <h2 style={{ marginBottom: 16 }}>داشبورد مسئول شعبه</h2>

      <div className="stats-grid">
        <div className="stat-card accent">
          <div className="stat-label">کاربران در انتظار تایید</div>
          <div className="stat-value">{data.pending_approvals_count ?? 0}</div>
          <div style={{ marginTop: 10 }}>
            <button className="btn btn-outline btn-sm" onClick={() => navigate('/users/pending')}>
              مشاهده
            </button>
          </div>
        </div>
        <div className="stat-card">
          <div className="stat-label">گزارش‌های این ماه</div>
          <div className="stat-value">{data.reports_this_month ?? 0}</div>
        </div>
        <div className="stat-card">
          <div className="stat-label">تایید شده در ماه جاری</div>
          <div className="stat-value">{data.growth?.new_approved_this_month ?? 0}</div>
        </div>
        <div className="stat-card">
          <div className="stat-label">تایید شده در ماه گذشته</div>
          <div className="stat-value">{data.growth?.new_approved_last_month ?? 0}</div>
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>وضعیت کاربران</h3>
        </div>
        <ResponsiveContainer width="100%" height={280}>
          <BarChart data={statusChartData}>
            <CartesianGrid strokeDasharray="3 3" />
            <XAxis dataKey="name" />
            <YAxis allowDecimals={false} />
            <Tooltip />
            <Bar dataKey="count" name="تعداد" fill="var(--color-primary)" />
          </BarChart>
        </ResponsiveContainer>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>کاربران به تفکیک نقش</h3>
        </div>
        {roleChartData.length > 0 ? (
          <ResponsiveContainer width="100%" height={280}>
            <BarChart data={roleChartData}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="name" />
              <YAxis allowDecimals={false} />
              <Tooltip />
              <Bar dataKey="count" name="تعداد" fill="var(--color-accent)" />
            </BarChart>
          </ResponsiveContainer>
        ) : (
          <EmptyState title="داده‌ای برای نمایش وجود ندارد." />
        )}
      </div>
    </div>
  )
}

function OrganizationManagerDashboard({ data, navigate }) {
  const usersByStatus = data.users_by_status || {}
  const totalUsers = Object.values(usersByStatus).reduce((a, b) => a + (b || 0), 0)
  const statusDonutData = Object.keys(STATUS_LABELS)
    .map((key) => ({ name: STATUS_LABELS[key], value: usersByStatus[key] || 0 }))
    .filter((d) => d.value > 0)

  const growthTrend = (data.growth_trend || []).map((row) => ({
    month: row.month,
    new_users: row.new_users,
  }))

  const branches = data.branch_comparison || []
  const branchColumns = [
    { key: 'branch_name', label: 'شعبه' },
    { key: 'user_count', label: 'تعداد کاربران' },
    { key: 'reports_this_month', label: 'گزارش‌های این ماه' },
  ]

  const mediaStats = data.media_stats || {}

  return (
    <div>
      <div className="dashboard-header-row">
        <h2 style={{ margin: 0 }}>داشبورد مسئول تشکل</h2>
        <button className="btn btn-primary" onClick={() => navigate('/ai-chat')}>
          <Icon name="chart" size={16} /> گزارش‌گیر هوشمند
        </button>
      </div>

      <div className="kpi-grid">
        <KpiCard
          icon="users"
          label="کل کاربران"
          value={totalUsers}
          gradient="linear-gradient(135deg,#12543e,#1a6f52)"
        />
        <KpiCard
          icon="book"
          label="مجموع گزارش‌ها"
          value={data.total_reports ?? 0}
          gradient="linear-gradient(135deg,#1a6f52,#2f8f6d)"
        />
        <KpiCard
          icon="pending"
          label="در انتظار تایید"
          value={data.pending_approvals_count ?? 0}
          gradient="linear-gradient(135deg,#b3922c,#d4af37)"
          action={
            <button className="kpi-action" onClick={() => navigate('/users/pending')}>
              مشاهده ←
            </button>
          }
        />
        <KpiCard
          icon="image"
          label="آیتم‌های گالری"
          value={mediaStats.gallery_items_count ?? 0}
          gradient="linear-gradient(135deg,#3d3d3d,#5a5a5a)"
        />
        <KpiCard
          icon="edit"
          label="مقالات منتشرشده"
          value={mediaStats.published_blog_articles_count ?? 0}
          gradient="linear-gradient(135deg,#0c3b2c,#12543e)"
        />
      </div>

      <div className="dashboard-grid-2col">
        <div className="card">
          <div className="card-header">
            <h3>روند رشد کاربران جدید (۶ ماه اخیر)</h3>
          </div>
          {growthTrend.length > 0 ? (
            <ResponsiveContainer width="100%" height={280}>
              <AreaChart data={growthTrend}>
                <defs>
                  <linearGradient id="growthGradient" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor="#d4af37" stopOpacity={0.55} />
                    <stop offset="95%" stopColor="#d4af37" stopOpacity={0.03} />
                  </linearGradient>
                </defs>
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis dataKey="month" />
                <YAxis allowDecimals={false} />
                <Tooltip />
                <Area
                  type="monotone"
                  dataKey="new_users"
                  name="کاربران جدید"
                  stroke="#b3922c"
                  strokeWidth={2.5}
                  fill="url(#growthGradient)"
                />
              </AreaChart>
            </ResponsiveContainer>
          ) : (
            <EmptyState title="داده‌ای برای نمایش وجود ندارد." />
          )}
        </div>

        <div className="card">
          <div className="card-header">
            <h3>وضعیت کاربران</h3>
          </div>
          {statusDonutData.length > 0 ? (
            <ResponsiveContainer width="100%" height={280}>
              <PieChart>
                <Pie
                  data={statusDonutData}
                  dataKey="value"
                  nameKey="name"
                  innerRadius={62}
                  outerRadius={95}
                  paddingAngle={2}
                  label={({ name, percent }) => `${name} ${(percent * 100).toFixed(0)}%`}
                >
                  {statusDonutData.map((entry, index) => (
                    <Cell key={entry.name} fill={DONUT_COLORS[index % DONUT_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip />
                <Legend />
              </PieChart>
            </ResponsiveContainer>
          ) : (
            <EmptyState title="داده‌ای برای نمایش وجود ندارد." />
          )}
        </div>
      </div>

      <div className="card">
        <div className="card-header">
          <h3>مقایسه شعبه‌ها</h3>
        </div>
        {branches.length > 0 ? (
          <ResponsiveContainer width="100%" height={300}>
            <BarChart data={branches}>
              <CartesianGrid strokeDasharray="3 3" vertical={false} />
              <XAxis dataKey="branch_name" />
              <YAxis allowDecimals={false} />
              <Tooltip />
              <Legend />
              <Bar dataKey="user_count" name="تعداد کاربران" fill="#12543e" radius={[6, 6, 0, 0]} />
              <Bar dataKey="reports_this_month" name="گزارش‌های این ماه" fill="#d4af37" radius={[6, 6, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        ) : null}
        <DataTable columns={branchColumns} rows={branches} emptyTitle="شعبه‌ای ثبت نشده است." />
      </div>
    </div>
  )
}
