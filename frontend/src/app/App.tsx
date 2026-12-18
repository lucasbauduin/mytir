import { BrowserRouter, Route, Routes } from 'react-router'

import { AppProviders } from '@/app/providers'
import { ProtectedRoute } from '@/features/auth/protected-route'
import { AppLayout } from '@/layouts/app-layout'
import { ActivationPage } from '@/pages/activation-page'
import { AttendanceSheetPage } from '@/pages/attendance-sheet-page'
import { CompetitionCreatePage } from '@/pages/competition-create-page'
import { CompetitionDetailPage } from '@/pages/competition-detail-page'
import { CompetitionsPage } from '@/pages/competitions-page'
import { ClubSettingsPage } from '@/pages/club-settings-page'
import { DisciplinesPage } from '@/pages/disciplines-page'
import { AgeCategoriesPage } from '@/pages/age-categories-page'
import { AuditLogsPage } from '@/pages/audit-logs-page'
import { EmailLogsPage } from '@/pages/email-logs-page'
import { EmailChangePage } from '@/pages/email-change-page'
import { ForgotPasswordPage } from '@/pages/forgot-password-page'
import { HomeEntry } from '@/pages/home-entry'
import { InvitationPage } from '@/pages/invitation-page'
import { DashboardPage } from '@/pages/dashboard-page'
import { LoginHistoryPage } from '@/pages/login-history-page'
import { LoginPage } from '@/pages/login-page'
import { NewsDetailPage } from '@/pages/news-detail-page'
import { NewsPage } from '@/pages/news-page'
import { NotificationsPage } from '@/pages/notifications-page'
import { MyHistoryPage } from '@/pages/my-history-page'
import { MyRegistrationsPage } from '@/pages/my-registrations-page'
import { RegistrationsPage } from '@/pages/registrations-page'
import { ProfilePage } from '@/pages/profile-page'
import { ResetPasswordPage } from '@/pages/reset-password-page'
import { ShootingRangesPage } from '@/pages/shooting-ranges-page'
import { SeasonDetailPage } from '@/pages/season-detail-page'
import { SeasonsPage } from '@/pages/seasons-page'
import { SessionsPage } from '@/pages/sessions-page'
import { StatsPage } from '@/pages/stats-page'
import { UserDetailPage } from '@/pages/user-detail-page'
import { UsersPage } from '@/pages/users-page'

export default function App() {
  return (
    <AppProviders>
      <BrowserRouter>
        <Routes>
          <Route path="/connexion" element={<LoginPage />} />
          <Route path="/activation" element={<ActivationPage />} />
          <Route path="/mot-de-passe-oublie" element={<ForgotPasswordPage />} />
          <Route path="/reinitialisation" element={<ResetPasswordPage />} />
          <Route path="/changement-email" element={<EmailChangePage />} />
          <Route element={<ProtectedRoute />}>
            <Route
              path="/series/:id/emargement"
              element={<AttendanceSheetPage />}
            />
            <Route element={<AppLayout />}>
              <Route index element={<HomeEntry />} />
              <Route path="/tableau-de-bord" element={<DashboardPage />} />
              <Route path="/profil" element={<ProfilePage />} />
              <Route path="/sessions" element={<SessionsPage />} />
              <Route
                path="/historique-connexions"
                element={<LoginHistoryPage />}
              />
              <Route path="/invitations" element={<InvitationPage />} />
              <Route path="/comptes" element={<UsersPage />} />
              <Route path="/comptes/:id" element={<UserDetailPage />} />
              <Route path="/competitions" element={<CompetitionsPage />} />
              <Route
                path="/competitions/nouvelle"
                element={<CompetitionCreatePage />}
              />
              <Route
                path="/competitions/:id"
                element={<CompetitionDetailPage />}
              />
              <Route
                path="/mes-inscriptions"
                element={<MyRegistrationsPage />}
              />
              <Route path="/mon-historique" element={<MyHistoryPage />} />
              <Route path="/inscriptions" element={<RegistrationsPage />} />
              <Route path="/statistiques" element={<StatsPage />} />
              <Route path="/saisons" element={<SeasonsPage />} />
              <Route path="/saisons/:id" element={<SeasonDetailPage />} />
              <Route path="/categories" element={<AgeCategoriesPage />} />
              <Route path="/disciplines" element={<DisciplinesPage />} />
              <Route path="/stands" element={<ShootingRangesPage />} />
              <Route path="/parametres-club" element={<ClubSettingsPage />} />
              <Route path="/actualites" element={<NewsPage />} />
              <Route path="/actualites/:id" element={<NewsDetailPage />} />
              <Route path="/notifications" element={<NotificationsPage />} />
              <Route path="/journal-emails" element={<EmailLogsPage />} />
              <Route path="/journal-audit" element={<AuditLogsPage />} />
            </Route>
          </Route>
        </Routes>
      </BrowserRouter>
    </AppProviders>
  )
}
