import React, { lazy, Suspense } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { AppProvider, useApp } from '@/context/AppContext';
import { PublicLayout } from '@/components/layout/PublicLayout';
import { WorkspaceLayout } from '@/components/layout/WorkspaceLayout';
import { ButtonLink, EmptyState, ErrorBoundary, PageLoader } from '@/design-system';
import { useDocumentTitle } from '@/shared/hooks/useAsync';

// Code-split feature modules
const HomePage = lazy(() => import('@/pages/public/HomePage').then((m) => ({ default: m.HomePage })));
const AboutPage = lazy(() => import('@/pages/public/AboutPage').then((m) => ({ default: m.AboutPage })));
const ResumePage = lazy(() => import('@/pages/public/ResumePage').then((m) => ({ default: m.ResumePage })));
const ReviewsPage = lazy(() => import('@/pages/public/ReviewsPage').then((m) => ({ default: m.ReviewsPage })));
const SocialHubPage = lazy(() => import('@/pages/public/SocialHubPage').then((m) => ({ default: m.SocialHubPage })));
const MobileAppDownloadPage = lazy(() =>
  import('@/pages/public/MobileAppDownloadPage').then((m) => ({ default: m.MobileAppDownloadPage })),
);
const PrivacyPolicyPage = lazy(() =>
  import('@/pages/public/PrivacyPolicyPage').then((m) => ({ default: m.PrivacyPolicyPage })),
);
const BlogIndexPage = lazy(() => import('@/pages/public/BlogPages').then((m) => ({ default: m.BlogIndexPage })));
const BlogShowPage = lazy(() => import('@/pages/public/BlogPages').then((m) => ({ default: m.BlogShowPage })));

const LoginPage = lazy(() => import('@/features/auth/AuthFeature').then((m) => ({ default: m.LoginPage })));
const RegisterPage = lazy(() => import('@/features/auth/AuthFeature').then((m) => ({ default: m.RegisterPage })));
const ForgotPasswordPage = lazy(() => import('@/features/auth/AuthFeature').then((m) => ({ default: m.ForgotPasswordPage })));
const ResetPasswordPage = lazy(() => import('@/features/auth/AuthFeature').then((m) => ({ default: m.ResetPasswordPage })));

const MarketplacePage = lazy(() => import('@/features/marketplace/MarketplaceFeature').then((m) => ({ default: m.MarketplacePage })));
const ProductDetailPage = lazy(() => import('@/features/marketplace/MarketplaceFeature').then((m) => ({ default: m.ProductDetailPage })));

const CartPage = lazy(() => import('@/features/commerce/CommerceFeature').then((m) => ({ default: m.CartPage })));
const CheckoutPage = lazy(() => import('@/features/commerce/CommerceFeature').then((m) => ({ default: m.CheckoutPage })));
const BuyerOrdersPage = lazy(() => import('@/features/commerce/CommerceFeature').then((m) => ({ default: m.BuyerOrdersPage })));

const UnifiedWorkspaceHub = lazy(() => import('@/features/workspace/UnifiedWorkspaceHub').then((m) => ({ default: m.UnifiedWorkspaceHub })));

const PostsListPage = lazy(() => import('@/pages/dashboard/DashboardPages').then((m) => ({ default: m.PostsListPage })));
const PostEditorPage = lazy(() => import('@/pages/dashboard/DashboardPages').then((m) => ({ default: m.PostEditorPage })));
const CommentsModerationPage = lazy(() => import('@/pages/dashboard/DashboardPages').then((m) => ({ default: m.CommentsModerationPage })));
const TaxonomyPage = lazy(() => import('@/pages/dashboard/DashboardPages').then((m) => ({ default: m.TaxonomyPage })));

const SellerProductsPage = lazy(() => import('@/pages/seller/SellerPages').then((m) => ({ default: m.SellerProductsPage })));
const SellerProductEditPage = lazy(() => import('@/pages/seller/SellerPages').then((m) => ({ default: m.SellerProductEditPage })));

const AccountSettingsPage = lazy(() => import('@/pages/settings/AccountSettingsPage').then((m) => ({ default: m.AccountSettingsPage })));

const AdminUsersPage = lazy(() => import('@/pages/admin/AdminPages').then((m) => ({ default: m.AdminUsersPage })));
const AdminOrdersPage = lazy(() => import('@/pages/admin/AdminPages').then((m) => ({ default: m.AdminOrdersPage })));
const AdminPaymentsPage = lazy(() => import('@/pages/admin/AdminPages').then((m) => ({ default: m.AdminPaymentsPage })));
const AdminInquiriesPage = lazy(() => import('@/pages/admin/AdminPages').then((m) => ({ default: m.AdminInquiriesPage })));
const AdminSettingsPage = lazy(() => import('@/pages/admin/AdminPages').then((m) => ({ default: m.AdminSettingsPage })));
const AdminPortfolioPage = lazy(() => import('@/components/workspace/PortfolioCmsPanel').then((m) => ({ default: m.AdminPortfolioPage })));
const AdminAutomationPage = lazy(() => import('@/components/workspace/AutomationConsolePanel').then((m) => ({ default: m.AdminAutomationPage })));
const AdminReportsPage = lazy(() => import('@/components/workspace/AdminReportsPage').then((m) => ({ default: m.AdminReportsPage })));
const AdminMediaPage = lazy(() => import('@/components/workspace/AdminMediaPage').then((m) => ({ default: m.AdminMediaPage })));
const AdminReviewsPage = lazy(() => import('@/components/workspace/AdminReviewsPage').then((m) => ({ default: m.AdminReviewsPage })));
const TelegramMiniAppPage = lazy(() => import('@/pages/telegram/TelegramMiniAppPage').then((m) => ({ default: m.TelegramMiniAppPage })));

function RequireAuth({ children }: { children: React.ReactNode }) {
  const { loading, user } = useApp();
  const location = useLocation();

  if (loading) return <PageLoader label="Restoring session..." />;
  if (!user) return <Navigate to="/login" state={{ from: `${location.pathname}${location.search}` }} replace />;

  return <>{children}</>;
}

function RequirePermission({ permissions, children }: { permissions: string[]; children: React.ReactNode }) {
  const { loading, user, hasAnyPermission } = useApp();
  const location = useLocation();

  if (loading) return <PageLoader label="Checking permissions..." />;
  if (!user) return <Navigate to="/login" state={{ from: `${location.pathname}${location.search}` }} replace />;
  if (!hasAnyPermission(...permissions)) {
    return (
      <div className="py-12">
        <EmptyState
          title="Permission Required"
          description={`Your account (${user.role_label}) does not hold the required permission (${permissions.join(' or ')}) for this section.`}
          action={<ButtonLink to="/dashboard" variant="secondary">Return to Workspace Hub</ButtonLink>}
        />
      </div>
    );
  }

  return <>{children}</>;
}

function NotFoundPage() {
  useDocumentTitle('404 — Not Found');
  return (
    <div className="mx-auto max-w-2xl px-4 py-20">
      <EmptyState
        title="404 — Page Not Found"
        description="The route you requested does not exist in this portfolio or API platform."
        action={<ButtonLink to="/" variant="primary">Back to Portfolio</ButtonLink>}
      />
    </div>
  );
}

function AppRoutes() {
  const location = useLocation();

  return (
    <ErrorBoundary resetKey={location.pathname}>
      <Suspense fallback={<PageLoader label="Loading view..." />}>
        <Routes>
          {/* Dedicated Standalone Telegram Admin Mini App (HMAC initData OR Admin Session) */}
          <Route path="/tg-admin" element={<TelegramMiniAppPage />} />
          <Route path="/tg-admin/*" element={<TelegramMiniAppPage />} />

          {/* Public Portfolio, Blog, Social, Auth & Marketplace */}
          <Route element={<PublicLayout />}>
            <Route path="/" element={<HomePage />} />
            <Route path="/about" element={<AboutPage />} />
            <Route path="/resume" element={<ResumePage />} />
            <Route path="/reviews" element={<ReviewsPage />} />
            <Route path="/social" element={<SocialHubPage />} />
            <Route path="/download" element={<MobileAppDownloadPage />} />
            <Route path="/privacy" element={<PrivacyPolicyPage />} />
            <Route path="/blog" element={<BlogIndexPage />} />
            <Route path="/blog/:slug" element={<BlogShowPage />} />
            <Route path="/marketplace" element={<MarketplacePage />} />
            <Route path="/marketplace/:slug" element={<ProductDetailPage />} />

            <Route path="/login" element={<LoginPage />} />
            <Route path="/register" element={<RegisterPage />} />
            <Route path="/forgot-password" element={<ForgotPasswordPage />} />
            <Route path="/reset-password/:token" element={<ResetPasswordPage />} />

            <Route path="/cart" element={<RequireAuth><CartPage /></RequireAuth>} />
            <Route path="/orders" element={<Navigate to="/dashboard/orders" replace />} />
            <Route path="/checkout/:orderNumber" element={<RequireAuth><CheckoutPage /></RequireAuth>} />

            <Route path="*" element={<NotFoundPage />} />
          </Route>

          {/* Unified Capability-Driven Workspace (User, Author, Seller, Admin & RBAC) */}
          <Route element={<RequireAuth><WorkspaceLayout /></RequireAuth>}>
            <Route path="/dashboard" element={<UnifiedWorkspaceHub />} />
            <Route path="/seller" element={<UnifiedWorkspaceHub />} />
            <Route path="/admin" element={<RequirePermission permissions={['admin:access']}><UnifiedWorkspaceHub /></RequirePermission>} />

            <Route path="/dashboard/posts" element={<PostsListPage />} />
            <Route path="/dashboard/posts/new" element={<RequirePermission permissions={['post:create']}><PostEditorPage /></RequirePermission>} />
            <Route path="/dashboard/posts/:id/edit" element={<PostEditorPage />} />
            <Route path="/dashboard/comments" element={<RequirePermission permissions={['comment:moderate']}><CommentsModerationPage /></RequirePermission>} />
            <Route path="/dashboard/taxonomy" element={<RequirePermission permissions={['taxonomy:manage']}><TaxonomyPage /></RequirePermission>} />
            <Route path="/dashboard/orders" element={<BuyerOrdersPage />} />

            <Route path="/seller/products" element={<RequirePermission permissions={['product:create', 'product:manage-any', 'product:review']}><SellerProductsPage /></RequirePermission>} />
            <Route path="/seller/products/new" element={<RequirePermission permissions={['product:create']}><SellerProductEditPage /></RequirePermission>} />
            <Route path="/seller/products/:id/edit" element={<RequirePermission permissions={['product:create', 'product:manage-any']}><SellerProductEditPage /></RequirePermission>} />

            <Route path="/admin/portfolio" element={<RequirePermission permissions={['settings:manage']}><AdminPortfolioPage /></RequirePermission>} />
            <Route path="/admin/media" element={<RequirePermission permissions={['settings:manage']}><AdminMediaPage /></RequirePermission>} />
            <Route path="/admin/automation" element={<RequirePermission permissions={['settings:manage']}><AdminAutomationPage /></RequirePermission>} />
            <Route path="/admin/users" element={<RequirePermission permissions={['user:manage', 'role:manage']}><AdminUsersPage /></RequirePermission>} />
            <Route path="/admin/orders" element={<RequirePermission permissions={['sale:view-any']}><AdminOrdersPage /></RequirePermission>} />
            <Route path="/admin/reports" element={<RequirePermission permissions={['sale:view-any']}><AdminReportsPage /></RequirePermission>} />
            <Route path="/admin/payments" element={<RequirePermission permissions={['payment:configure']}><AdminPaymentsPage /></RequirePermission>} />
            <Route path="/admin/inquiries" element={<RequirePermission permissions={['inquiry:manage']}><AdminInquiriesPage /></RequirePermission>} />
            <Route path="/admin/reviews" element={<RequirePermission permissions={['inquiry:manage']}><AdminReviewsPage /></RequirePermission>} />
            <Route path="/admin/settings" element={<RequirePermission permissions={['settings:manage']}><AdminSettingsPage /></RequirePermission>} />

            <Route path="/settings" element={<AccountSettingsPage />} />
            <Route path="/settings/*" element={<Navigate to="/settings" replace />} />
          </Route>
        </Routes>
      </Suspense>
    </ErrorBoundary>
  );
}

export function App() {
  return (
    <AppProvider>
      <BrowserRouter>
        <AppRoutes />
      </BrowserRouter>
    </AppProvider>
  );
}
