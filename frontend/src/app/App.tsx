import { BrowserRouter, Route, Routes } from 'react-router'

import { AppProviders } from '@/app/providers'
import { ProtectedRoute } from '@/features/auth/protected-route'
import { AppLayout } from '@/layouts/app-layout'
import { HomePage } from '@/pages/home-page'
import { LoginPage } from '@/pages/login-page'

export default function App() {
  return (
    <AppProviders>
      <BrowserRouter>
        <Routes>
          <Route path="/connexion" element={<LoginPage />} />
          <Route element={<ProtectedRoute />}>
            <Route element={<AppLayout />}>
              <Route index element={<HomePage />} />
            </Route>
          </Route>
        </Routes>
      </BrowserRouter>
    </AppProviders>
  )
}
