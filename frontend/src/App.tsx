import { BrowserRouter, Navigate, Route, Routes } from 'react-router'
import { AuthProvider } from './auth/AuthContext'
import { BabyProvider } from './baby/BabyContext'
import Layout from './components/Layout'
import ProtectedRoute from './components/ProtectedRoute'
import AuthForm from './pages/AuthForm'
import DiaperPage from './pages/DiaperPage'
import FeedingPage from './pages/feeding/FeedingPage'
import HomePage from './pages/HomePage'
import MorePage from './pages/MorePage'
import WeightPage from './pages/WeightPage'

export default function App() {
  return (
    <AuthProvider>
      <BrowserRouter>
        <Routes>
          <Route path="/login" element={<AuthForm mode="login" />} />
          <Route path="/register" element={<AuthForm mode="register" />} />
          <Route element={<ProtectedRoute />}>
            <Route
              element={
                <BabyProvider>
                  <Layout />
                </BabyProvider>
              }
            >
              <Route path="/" element={<HomePage />} />
              <Route path="/feeding" element={<FeedingPage />} />
              <Route path="/diapers" element={<DiaperPage />} />
              <Route path="/weight" element={<WeightPage />} />
              <Route path="/more" element={<MorePage />} />
            </Route>
          </Route>
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </BrowserRouter>
    </AuthProvider>
  )
}
