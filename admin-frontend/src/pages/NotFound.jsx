import { Link } from 'react-router-dom'
import Icon from '../components/Icon'

export default function NotFound() {
  return (
    <div className="empty-state">
      <div className="icon">
        <Icon name="search" size={32} />
      </div>
      <h2>صفحه یافت نشد</h2>
      <p>صفحه مورد نظر شما وجود ندارد یا حذف شده است.</p>
      <Link to="/" className="btn btn-primary">
        بازگشت به داشبورد
      </Link>
    </div>
  )
}
