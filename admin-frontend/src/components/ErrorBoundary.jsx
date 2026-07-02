import { Component } from 'react'
import Icon from './Icon'

export default class ErrorBoundary extends Component {
  constructor(props) {
    super(props)
    this.state = { hasError: false }
  }

  static getDerivedStateFromError() {
    return { hasError: true }
  }

  componentDidCatch(error, info) {
    // eslint-disable-next-line no-console
    console.error('خطای غیرمنتظره در رابط کاربری:', error, info)
  }

  render() {
    if (this.state.hasError) {
      return (
        <div className="centered-page">
          <div className="auth-card" style={{ textAlign: 'center' }}>
            <div style={{ marginBottom: 10, color: 'var(--color-danger)' }}>
              <Icon name="warning" size={40} />
            </div>
            <h2 style={{ color: 'var(--color-danger)' }}>مشکلی پیش آمد</h2>
            <p style={{ color: 'var(--color-text-muted)' }}>
              خطای غیرمنتظره‌ای در بارگذاری این بخش رخ داد. لطفا صفحه را دوباره بارگذاری کنید.
            </p>
            <button className="btn btn-primary" onClick={() => window.location.reload()}>
              بارگذاری مجدد صفحه
            </button>
          </div>
        </div>
      )
    }
    return this.props.children
  }
}
