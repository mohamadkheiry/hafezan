import { lazy, Suspense } from 'react'
import { Routes, Route } from 'react-router-dom'
import AdminLayout from './layouts/AdminLayout'
import { RequireAuth, RequirePermission } from './components/RequireAuth'
import LoadingSpinner from './components/LoadingSpinner'

import Login from './pages/Login'
import PendingApproval from './pages/PendingApproval'
import NotFound from './pages/NotFound'

const Register = lazy(() => import('./pages/Register'))
const Dashboard = lazy(() => import('./pages/Dashboard'))
const Profile = lazy(() => import('./pages/Profile'))

const UserList = lazy(() => import('./pages/users/List'))
const UserForm = lazy(() => import('./pages/users/Form'))
const PendingApprovals = lazy(() => import('./pages/users/PendingApprovals'))

const BranchList = lazy(() => import('./pages/branches/List'))
const BranchForm = lazy(() => import('./pages/branches/Form'))

const LearnerReportList = lazy(() => import('./pages/reports/learner/List'))
const LearnerReportForm = lazy(() => import('./pages/reports/learner/Form'))
const TeacherReportList = lazy(() => import('./pages/reports/teacher/List'))
const TeacherReportForm = lazy(() => import('./pages/reports/teacher/Form'))
const AssignmentList = lazy(() => import('./pages/assignments/List'))

const Homepage = lazy(() => import('./pages/cms/Homepage'))
const News = lazy(() => import('./pages/cms/News'))
const Announcements = lazy(() => import('./pages/cms/Announcements'))
const Events = lazy(() => import('./pages/cms/Events'))
const Gallery = lazy(() => import('./pages/cms/Gallery'))
const StaticPages = lazy(() => import('./pages/cms/StaticPages'))
const SiteSettings = lazy(() => import('./pages/cms/SiteSettings'))
const SeoSettings = lazy(() => import('./pages/cms/SeoSettings'))
const Fonts = lazy(() => import('./pages/cms/Fonts'))

const BlogCategories = lazy(() => import('./pages/blog/Categories'))
const BlogTags = lazy(() => import('./pages/blog/Tags'))
const BlogArticles = lazy(() => import('./pages/blog/Articles'))
const BlogArticleForm = lazy(() => import('./pages/blog/ArticleForm'))
const BlogTopicQueue = lazy(() => import('./pages/blog/TopicQueue'))
const AiSettings = lazy(() => import('./pages/blog/AiSettings'))
const AiJobs = lazy(() => import('./pages/blog/AiJobs'))

const NotificationCenter = lazy(() => import('./pages/notifications/Center'))
const AuditLogViewer = lazy(() => import('./pages/audit/LogViewer'))
const AiChatReports = lazy(() => import('./pages/AiChatReports'))

function Loadable({ children }) {
  return <Suspense fallback={<LoadingSpinner />}>{children}</Suspense>
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route
        path="/register"
        element={
          <Loadable>
            <Register />
          </Loadable>
        }
      />

      <Route element={<RequireAuth />}>
        <Route path="/pending-approval" element={<PendingApproval />} />

        <Route element={<AdminLayout />}>
          <Route
            path="/"
            element={
              <Loadable>
                <Dashboard />
              </Loadable>
            }
          />
          <Route
            path="/profile"
            element={
              <Loadable>
                <Profile />
              </Loadable>
            }
          />

          <Route element={<RequirePermission permission="manage_users" />}>
            <Route
              path="/users"
              element={
                <Loadable>
                  <UserList />
                </Loadable>
              }
            />
            <Route
              path="/users/new"
              element={
                <Loadable>
                  <UserForm />
                </Loadable>
              }
            />
            <Route
              path="/users/:id/edit"
              element={
                <Loadable>
                  <UserForm />
                </Loadable>
              }
            />
          </Route>
          <Route element={<RequirePermission permission="approve_users" />}>
            <Route
              path="/users/pending"
              element={
                <Loadable>
                  <PendingApprovals />
                </Loadable>
              }
            />
          </Route>
          <Route element={<RequirePermission permission="manage_branches" />}>
            <Route
              path="/branches"
              element={
                <Loadable>
                  <BranchList />
                </Loadable>
              }
            />
            <Route
              path="/branches/new"
              element={
                <Loadable>
                  <BranchForm />
                </Loadable>
              }
            />
            <Route
              path="/branches/:id/edit"
              element={
                <Loadable>
                  <BranchForm />
                </Loadable>
              }
            />
          </Route>

          <Route
            path="/reports/learner"
            element={
              <Loadable>
                <LearnerReportList />
              </Loadable>
            }
          />
          <Route
            path="/reports/learner/new"
            element={
              <Loadable>
                <LearnerReportForm />
              </Loadable>
            }
          />
          <Route
            path="/reports/learner/:id/edit"
            element={
              <Loadable>
                <LearnerReportForm />
              </Loadable>
            }
          />
          <Route
            path="/reports/teacher"
            element={
              <Loadable>
                <TeacherReportList />
              </Loadable>
            }
          />
          <Route
            path="/reports/teacher/new"
            element={
              <Loadable>
                <TeacherReportForm />
              </Loadable>
            }
          />
          <Route
            path="/reports/teacher/:id/edit"
            element={
              <Loadable>
                <TeacherReportForm />
              </Loadable>
            }
          />

          <Route element={<RequirePermission permission="manage_assignments" />}>
            <Route
              path="/assignments"
              element={
                <Loadable>
                  <AssignmentList />
                </Loadable>
              }
            />
          </Route>

          <Route element={<RequirePermission permission="manage_cms" />}>
            <Route
              path="/cms/homepage"
              element={
                <Loadable>
                  <Homepage />
                </Loadable>
              }
            />
            <Route
              path="/cms/news"
              element={
                <Loadable>
                  <News />
                </Loadable>
              }
            />
            <Route
              path="/cms/announcements"
              element={
                <Loadable>
                  <Announcements />
                </Loadable>
              }
            />
            <Route
              path="/cms/events"
              element={
                <Loadable>
                  <Events />
                </Loadable>
              }
            />
            <Route
              path="/cms/pages"
              element={
                <Loadable>
                  <StaticPages />
                </Loadable>
              }
            />
          </Route>
          <Route element={<RequirePermission permission="manage_gallery" />}>
            <Route
              path="/cms/gallery"
              element={
                <Loadable>
                  <Gallery />
                </Loadable>
              }
            />
          </Route>
          <Route element={<RequirePermission permission="manage_settings" />}>
            <Route
              path="/cms/settings"
              element={
                <Loadable>
                  <SiteSettings />
                </Loadable>
              }
            />
            <Route
              path="/cms/seo"
              element={
                <Loadable>
                  <SeoSettings />
                </Loadable>
              }
            />
            <Route
              path="/cms/fonts"
              element={
                <Loadable>
                  <Fonts />
                </Loadable>
              }
            />
          </Route>

          <Route element={<RequirePermission permission="manage_blog" />}>
            <Route
              path="/blog/categories"
              element={
                <Loadable>
                  <BlogCategories />
                </Loadable>
              }
            />
            <Route
              path="/blog/tags"
              element={
                <Loadable>
                  <BlogTags />
                </Loadable>
              }
            />
            <Route
              path="/blog/articles"
              element={
                <Loadable>
                  <BlogArticles />
                </Loadable>
              }
            />
            <Route
              path="/blog/articles/new"
              element={
                <Loadable>
                  <BlogArticleForm />
                </Loadable>
              }
            />
            <Route
              path="/blog/articles/:id/edit"
              element={
                <Loadable>
                  <BlogArticleForm />
                </Loadable>
              }
            />
            <Route
              path="/blog/topics"
              element={
                <Loadable>
                  <BlogTopicQueue />
                </Loadable>
              }
            />
          </Route>
          <Route element={<RequirePermission permission="manage_ai_settings" />}>
            <Route
              path="/blog/ai-settings"
              element={
                <Loadable>
                  <AiSettings />
                </Loadable>
              }
            />
            <Route
              path="/blog/ai-jobs"
              element={
                <Loadable>
                  <AiJobs />
                </Loadable>
              }
            />
            <Route
              path="/ai-chat"
              element={
                <Loadable>
                  <AiChatReports />
                </Loadable>
              }
            />
          </Route>

          <Route
            path="/notifications"
            element={
              <Loadable>
                <NotificationCenter />
              </Loadable>
            }
          />
          <Route element={<RequirePermission permission="view_audit_log" />}>
            <Route
              path="/audit-logs"
              element={
                <Loadable>
                  <AuditLogViewer />
                </Loadable>
              }
            />
          </Route>

          <Route path="*" element={<NotFound />} />
        </Route>
      </Route>
    </Routes>
  )
}
