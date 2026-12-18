import { BrowserRouter, Route, Routes } from 'react-router'

import { AppProviders } from '@/app/providers'
import { ProtectedRoute } from '@/features/auth/protected-route'
import { AppLayout } from '@/layouts/app-layout'
import { ActivationPage } from '@/pages/activation-page'
import { ForgotPasswordPage } from '@/pages/forgot-password-page'
import { HomePage } from '@/pages/home-page'
import { InvitationPage } from '@/pages/invitation-page'
import { LoginPage } from '@/pages/login-page'
import { ResetPasswordPage } from '@/pages/reset-password-page'

export default function App() {
  return (
    <AppProviders>
      <BrowserRouter>
        <Routes>
          <Route path="/connexion" element={<LoginPage />} />
          <Route path="/activation" element={<ActivationPage />} />
          <Route path="/mot-de-passe-oublie" element={<ForgotPasswordPage />} />
          <Route path="/reinitialisation" element={<ResetPasswordPage />} />
          <Route element={<ProtectedRoute />}>
            <Route element={<AppLayout />}>
              <Route index element={<HomePage />} />
              <Route path="/invitations" element={<InvitationPage />} />
            </Route>
          </Route>
        </Routes>
      </BrowserRouter>
    </AppProviders>
  )
}
