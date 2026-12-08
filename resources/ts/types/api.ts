export type AccountRole = 'user' | 'seller' | 'admin';

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  initials: string;
  role: AccountRole;
  role_label: string;
  email_verified: boolean;
  suspended?: boolean;
  suspended_at?: string | null;
  posts_count?: number;
  products_count?: number;
  orders_count?: number;
  created_at: string | null;
  permissions?: string[];
  dashboard_path?: string;
}

export interface CvAction {
  visible: boolean;
  label: string;
  url: string;
  external: boolean;
  mode: 'uploaded' | 'external' | 'resume' | 'hidden';
}

export interface SocialLink {
  label: string;
  url: string;
  handle: string | null;
}

export interface AssistantCapabilities {
  ai_ready: boolean;
  ai_provider: string;
  ai_provider_name?: string;
  telegram_ready: boolean;
  telegram_bot_username: string | null;
  mcp_public_enabled: boolean;
}

export type LayoutPresetId =
  | 'patch-bay-studio'
  | 'visual-hero-showcase'
  | 'blueprint-architect'
  | 'bento-command';

export type ThemePresetId =
  | 'autonomous-emerald'
  | 'whaleforge-ocean'
  | 'neural-violet'
  | 'command-amber'
  | 'sentinel-crimson'
  | 'monochrome-studio';

export type RadiusPresetId = 'sharp' | 'balanced' | 'soft';

export interface SiteAppearanceSections {
  show_patch_bay: boolean;
  show_ai_brain_explainer: boolean;
  show_why_hire: boolean;
  show_impact_blueprint: boolean;
  show_standards: boolean;
  show_projects: boolean;
  show_ecosystem: boolean;
  show_capabilities: boolean;
  show_packages: boolean;
  show_articles: boolean;
  show_reviews: boolean;
  show_faq: boolean;
  show_hire_form: boolean;
}

export interface SiteAppearanceConfig {
  layout_preset: LayoutPresetId;
  theme_preset: ThemePresetId;
  radius: RadiusPresetId;
  background_grid: 'on' | 'off';
  hero_image_url: string;
  sections: SiteAppearanceSections;
}

export interface SiteAnnouncementConfig {
  enabled: boolean;
  text: string;
  cta_label: string;
  cta_url: string;
  tone: 'accent' | 'amber' | 'neutral';
}

export interface SiteConfig {
  brand_name: string;
  brand_mark: string;
  availability_status: string;
  availability_text: string;
  work_preference: string;
  timezone: string;
  response_sla: string;
  currency: string;
  cv_action: CvAction;
  links: Record<string, SocialLink>;
  php_version: string;
  appearance?: SiteAppearanceConfig;
  announcement?: SiteAnnouncementConfig;
}

export interface BootstrapPayload {
  site: SiteConfig;
  user: AuthUser | null;
  cart_count: number;
  enabled_gateways_count: number;
  assistant?: AssistantCapabilities;
}

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export interface Category {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  posts_count: number;
}

export interface Tag {
  id: number;
  name: string;
  slug: string;
  posts_count: number;
}

export interface PostSummary {
  id: number;
  title: string;
  slug: string;
  excerpt: string | null;
  meta_title?: string | null;
  meta_description?: string | null;
  og_image_url?: string | null;
  canonical_url?: string | null;
  status: 'draft' | 'published' | 'archived';
  status_label: string;
  reading_time: number;
  word_count: number;
  view_count: number;
  is_featured: boolean;
  published_at: string | null;
  deleted_at?: string | null;
  created_at: string | null;
  updated_at: string | null;
  author: { id: number; name: string; initials: string } | null;
  category: Category | null;
  tags: Tag[];
}

export interface PostDetail extends PostSummary {
  body_html: string;
  body?: string;
  category_id?: number | null;
  tag_ids?: number[];
}

export interface TocHeading {
  id: string;
  text: string;
  level: number;
}

export interface CommentItem {
  id: number;
  post_id: number;
  post_title: string | null;
  post_slug: string | null;
  author_name: string;
  author_initials: string;
  body: string;
  status: 'pending' | 'approved' | 'rejected';
  status_label: string;
  created_at: string | null;
}

export interface ProductCategory {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  products_count: number;
}

export interface Product {
  id: number;
  name: string;
  slug: string;
  tagline: string;
  description?: string;
  description_html?: string;
  meta_title?: string | null;
  meta_description?: string | null;
  review_notes?: string | null;
  pricing_model: 'free' | 'one_time' | 'subscription';
  price_cents: number;
  formatted_price: string;
  is_free: boolean;
  currency: string;
  license_type: 'personal' | 'commercial' | 'enterprise' | 'mit';
  license_label: string;
  version: string;
  changelog: string | null;
  demo_url: string | null;
  docs_url: string | null;
  repo_url: string | null;
  composer_package: string | null;
  requirements: string[];
  features: string[];
  status: 'draft' | 'submitted' | 'published' | 'archived';
  status_label: string;
  is_featured: boolean;
  downloads_count: number;
  sales_count: number;
  has_artifact: boolean;
  artifact_name: string | null;
  artifact_size: number | null;
  owned: boolean;
  published_at: string | null;
  category: ProductCategory | null;
  seller: { id: number; name: string; initials: string } | null;
  product_category_id?: number | null;
}

export interface PublicGateway {
  driver: string;
  display_name: string;
  description: string | null;
  mode: 'live' | 'sandbox';
  supported_currencies: string[];
  instructions: string | null;
  account_details: string | null;
  supported_assets?: string | null;
  accepted_coins?: string[];
  default_coin?: string | null;
  requires_manual_reference: boolean;
}

export interface AdminGateway {
  driver: string;
  display_name: string;
  description: string | null;
  is_enabled: boolean;
  mode: 'live' | 'sandbox';
  supported_currencies: string[];
  public_config: Record<string, string>;
  secret_status: Record<string, boolean>;
  is_ready: boolean;
  readiness_errors: string[];
  webhook_url?: string;
  callback_url?: string;
  sort_order: number;
  last_verified_at: string | null;
}

export interface PaymentRecord {
  id: number;
  gateway_driver: string;
  mode: string;
  status: string;
  status_label: string;
  amount_cents: number;
  formatted_amount: string;
  currency: string;
  provider_reference: string | null;
  manual_reference: string | null;
  manual_sender: string | null;
  failure_reason: string | null;
  paid_at: string | null;
  refunded_at: string | null;
  created_at: string | null;
}

export interface EntitlementRecord {
  id: number;
  product_id: number;
  product_name: string | null;
  product_slug: string | null;
  license_key: string;
  license_type: string;
  status: string;
  downloads_count: number;
  download_url: string;
  granted_at: string | null;
  revoked_at: string | null;
}

export interface OrderRecord {
  id: number;
  order_number: string;
  invoice_number: string;
  status: 'pending' | 'processing' | 'paid' | 'failed' | 'cancelled' | 'refunded';
  status_label: string;
  is_paid: boolean;
  is_payable: boolean;
  purchase_flow: string;
  currency: string;
  subtotal_cents: number;
  formatted_subtotal: string;
  tax_cents: number;
  formatted_tax: string;
  total_cents: number;
  formatted_total: string;
  gateway_driver: string | null;
  billing_name: string;
  billing_email: string;
  billing_company: string | null;
  billing_address: string | null;
  notes: string | null;
  invoice_url: string;
  invoice_download_url: string;
  paid_at: string | null;
  refunded_at: string | null;
  cancelled_at: string | null;
  expires_at: string | null;
  created_at: string | null;
  buyer: { id: number; name: string; email: string } | null;
  items: Array<{
    id: number;
    product_id: number;
    product_name: string;
    product_version: string;
    license_type: string;
    quantity: number;
    unit_price_cents: number;
    line_total_cents: number;
    formatted_line_total: string;
  }>;
  payments: PaymentRecord[];
  entitlements: EntitlementRecord[];
}

export interface CartResponse {
  items: Array<{ id: number; product_id: number; saved_for_later: boolean; product: Product }>;
  saved_items: Array<{ id: number; product_id: number; saved_for_later: boolean; product: Product }>;
  summary: {
    count: number;
    currency: string;
    subtotal_cents: number;
    formatted_subtotal: string;
    tax_rate_bps: number;
    tax_cents: number;
    formatted_tax: string;
    total_cents: number;
    formatted_total: string;
  };
}

export interface PortfolioHighlightItem {
  id: number;
  kind: 'stat' | 'why_hire' | 'why_hire_me' | 'impact_step' | 'impact_blueprint' | 'standard' | 'principle' | 'faq' | 'ecosystem';
  badge: string | null;
  title: string;
  label: string;
  subtitle: string | null;
  value: string;
  metric: string | null;
  detail: string;
  summary: string;
  details: string | null;
  sort_order?: number;
  is_published?: boolean;
}

export interface HiringRoleItem {
  value: string;
  label: string;
  label_bn: string;
  track: string;
  summary: string;
  skills: string[];
  default_subject: string;
}

export interface EngagementModelItem {
  value: string;
  label: string;
  label_bn: string;
}

export interface MobileReleaseItem {
  tag: string;
  version: string;
  title: string;
  apk_name: string;
  apk_download_url: string;
  direct_download_url: string;
  github_release_url: string;
  size_bytes: number;
  size_label: string;
  sha256: string | null;
  min_android: string;
  published_at: string | null;
  release_notes: string;
  github_download_count: number;
  has_apk: boolean;
}

export interface MobileReleaseCatalog {
  repo: string;
  github_releases_url: string;
  site_download_count: number;
  latest: MobileReleaseItem;
  versions: MobileReleaseItem[];
}

export interface PortfolioPayload {
  author: {
    name: string;
    short_name: string;
    role: string;
    tagline: string;
    location: string;
    years_of_experience: number;
    bio: string;
    long_bio: string;
    availability_status: string;
    availability_text: string;
    work_preference: string;
    timezone: string;
    response_sla: string;
    cv_action: CvAction;
    links: Record<string, SocialLink>;
  };
  engineering_standards: PortfolioHighlightItem[];
  why_hire_me: PortfolioHighlightItem[];
  impact_blueprint: PortfolioHighlightItem[];
  principles: PortfolioHighlightItem[];
  hiring_faq?: PortfolioHighlightItem[];
  faqs?: PortfolioHighlightItem[];
  ecosystem?: PortfolioHighlightItem[];
  expertise: Array<{ id?: number; title: string; domain: string; description: string; icon: string; tags: string[] }>;
  projects: Array<{
    id?: number;
    name: string;
    slug?: string;
    role: string;
    metric: string;
    scale: string;
    summary: string;
    outcome: string;
    architecture_notes: string;
    stack: string[];
    url: string | null;
    live_url?: string | null;
    repo_url?: string | null;
    is_featured?: boolean;
  }>;
  experience: Array<{
    id?: number;
    company: string;
    role?: string;
    location?: string | null;
    period: string;
    summary?: string | null;
    is_current?: boolean;
    stack?: string[];
    roles: Array<{
      title: string;
      period: string;
      highlights: Array<{ text: string; stack: string[] }>;
    }>;
  }>;
  stats: Array<{ label: string; value: string }>;
  featured_posts: PostSummary[];
  featured_products: Product[];
  reviews_summary?: CustomerReviewSummary;
  featured_reviews?: CustomerReviewItem[];
  hiring_roles?: HiringRoleItem[];
  engagement_models?: EngagementModelItem[];
}

export interface PortfolioProfileRecord {
  id: number;
  name: string;
  short_name: string;
  role: string;
  tagline: string;
  location: string;
  years_of_experience: number;
  bio: string;
  long_bio: string;
  work_preference: string;
  timezone: string;
  response_sla: string;
  availability_status: 'open' | 'consulting' | 'unavailable';
  availability_text: string;
  email: string | null;
  github_url: string | null;
  github_handle: string | null;
  linkedin_url: string | null;
  x_url: string | null;
  x_handle: string | null;
  default_seo_title: string | null;
  default_seo_description: string | null;
  default_seo_keywords: string | null;
}

export interface PortfolioExperienceRecord {
  id: number;
  company: string;
  role: string;
  location: string | null;
  period: string;
  summary: string | null;
  highlights: Array<{ text: string; stack: string[] }>;
  stack: string[];
  is_current: boolean;
  sort_order: number;
  is_published: boolean;
}

export interface PortfolioProjectRecord {
  id: number;
  name: string;
  slug: string;
  role: string;
  metric: string;
  scale: string;
  summary: string;
  outcome: string;
  architecture_notes: string | null;
  stack: string[];
  live_url: string | null;
  repo_url: string | null;
  is_featured: boolean;
  sort_order: number;
  is_published: boolean;
}

export interface PortfolioCapabilityRecord {
  id: number;
  title: string;
  domain: string;
  description: string;
  icon: string;
  tags: string[];
  sort_order: number;
  is_published: boolean;
}

export interface SeoPageRecord {
  id: number;
  route_key: string;
  title: string;
  description: string;
  keywords: string | null;
  og_type: 'website' | 'profile' | 'article';
}

export interface PortfolioCmsPayload {
  profile: PortfolioProfileRecord;
  experiences: PortfolioExperienceRecord[];
  projects: PortfolioProjectRecord[];
  capabilities: PortfolioCapabilityRecord[];
  highlights: PortfolioHighlightItem[];
  seo_pages: SeoPageRecord[];
  highlight_kinds: string[];
}

export interface ContactInquiryRecord {
  id: number;
  name: string;
  email: string;
  company: string | null;
  type: string;
  type_label: string;
  hiring_role?: string | null;
  hiring_role_label?: string | null;
  engagement_model?: string | null;
  engagement_model_label?: string | null;
  subject: string;
  message: string;
  status: 'new' | 'read' | 'replied' | 'archived';
  status_label: string;
  admin_notes: string | null;
  replied_at: string | null;
  created_at: string | null;
}

export interface PersonalToken {
  id: number;
  name: string;
  abilities: string[];
  last_used_at: string | null;
  expires_at?: string | null;
  created_at: string | null;
}

export interface ActiveSessionItem {
  id: string;
  ip_address: string | null;
  user_agent: string;
  is_current: boolean;
  last_active_at: string;
}

export interface AdminSettingsPayload {
  brand_name: string;
  brand_mark: string;
  availability_status: string;
  availability_text: string;
  work_preference: string;
  timezone: string;
  response_sla: string;
  cv_mode: 'uploaded' | 'external' | 'resume' | 'hidden';
  cv_external_url: string | null;
  cv_file_name: string;
  has_uploaded_cv: boolean;
  cv_downloads_count: number;
  cv_action: CvAction;
  currency: string;
  tax_rate_bps: number;
  business_name: string;
  billing_email: string;
  business_address: string;
  tax_id: string;
  invoice_footer: string;
  appearance: SiteAppearanceConfig;
  announcement: SiteAnnouncementConfig;
}

export interface WorkspaceBadges {
  pending_comments?: number;
  pending_reviews?: number;
  pending_review_products?: number;
  pending_manual_orders?: number;
  unread_inquiries?: number;
  pending_customer_reviews?: number;
  active_handoffs?: number;
}

export interface DailyTelemetryPoint {
  date: string;
  label: string;
  orders: number;
  paid_orders: number;
  revenue_cents: number;
}

export interface PlatformPostureAlert {
  code: string;
  severity: 'warning' | 'info' | 'success';
  title: string;
  detail: string;
  action_to: string;
  action_label: string;
}

export interface PlatformAnalyticsPayload {
  daily_30d: DailyTelemetryPoint[];
  order_pipeline: {
    pending: number;
    processing: number;
    paid: number;
    cancelled_or_refunded: number;
  };
  financial_by_currency: Array<{
    currency: string;
    order_count: number;
    paid_cents: number;
    formatted_paid: string;
    pending_cents: number;
    formatted_pending: string;
  }>;
  this_month: {
    revenue_cents: number;
    formatted_revenue: string;
    paid_orders: number;
    new_users: number;
    inquiries: number;
    published_posts: number;
  };
  posture_alerts: PlatformPostureAlert[];
}

export interface RevenueReportPayload {
  summary: {
    currency: string;
    total_revenue_12m_cents: number;
    formatted_total_revenue_12m: string;
    total_paid_orders_12m: number;
    total_orders_12m: number;
    formatted_avg_order: string;
  };
  monthly: Array<{
    month: string;
    label: string;
    short_label: string;
    orders: number;
    paid_orders: number;
    revenue_cents: number;
    formatted_revenue: string;
  }>;
  by_gateway: Array<{
    driver: string;
    paid_count: number;
    revenue_cents: number;
    formatted_revenue: string;
  }>;
  top_packages: Array<{
    product_name: string;
    sales_count: number;
    gross_cents: number;
    formatted_gross: string;
  }>;
  selected_month: string;
  drilldown_orders: Array<{
    id: number;
    order_number: string;
    billing_name: string;
    billing_email: string;
    status: string;
    status_label: string;
    formatted_total: string;
    created_at: string | null;
  }>;
}

export interface MediaAssetItem {
  id: string;
  name: string;
  url: string;
  source: 'uploaded' | 'builtin';
  size_bytes: number;
  width: number | null;
  height: number | null;
  mime: string;
  deletable: boolean;
  updated_at: string;
}

export interface SystemDiagnosticsPayload {
  runtime: {
    php_version: string;
    laravel_version: string;
    environment: string;
    app_debug: boolean;
    timezone: string;
    database_driver: string;
    cache_store: string;
    queue_connection: string;
    session_driver: string;
    storage_writable: boolean;
    cache_version: number;
  };
  cron_jobs: {
    hosting: Array<{ label: string; schedule: string; command: string }>;
    webhooks: Array<{ label: string; url: string }>;
  };
}

export interface WorkspaceAuditItem {
  id: number;
  action: string;
  actor_name: string;
  auditable_type: string | null;
  created_at: string | null;
}

export interface WorkspaceOverviewPayload {
  badges?: WorkspaceBadges;
  personal: {
    metrics: {
      total_posts: number;
      published_posts: number;
      draft_posts: number;
      archived_posts: number;
      total_views: number;
      total_comments: number;
      pending_comments: number;
      buyer_orders: number;
      active_licenses: number;
    };
    recent_posts: PostSummary[];
    pending_comments: CommentItem[];
  };
  commerce: {
    scope: 'seller' | 'platform';
    metrics: {
      total_products: number;
      published_products: number;
      pending_review_products: number;
      total_sales: number;
      gross_cents: number;
      formatted_gross: string;
      commission_cents: number;
      formatted_commission: string;
      net_cents: number;
      formatted_net: string;
    };
    recent_products: Product[];
  } | null;
  platform: {
    metrics: {
      total_users: number;
      users_by_role: Record<string, number>;
      published_posts: number;
      total_products: number;
      paid_orders: number;
      total_orders: number;
      pending_manual_verifications: number;
      revenue_cents: number;
      formatted_revenue: string;
      enabled_gateways: number;
      total_gateways?: number;
      unread_inquiries: number;
      active_handoffs?: number;
      cv_downloads: number;
      php_version: string;
      laravel_version: string;
    };
    recent_audit?: WorkspaceAuditItem[];
    analytics?: PlatformAnalyticsPayload;
  } | null;
}

export interface AuditLogItem {
  id: number;
  action: string;
  auditable_type: string | null;
  auditable_id: string | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  actor: { id: number; name: string; email: string } | null;
  created_at: string | null;
}

export interface AiMessageItem {
  id: number;
  sender_type: 'visitor' | 'ai_agent' | 'human_admin' | 'system' | 'ai' | 'admin';
  sender_name: string | null;
  body: string;
  tool_calls: Array<{ tool: string }>;
  feedback?: 'helpful' | 'unhelpful' | null;
  suggests_human_handoff?: boolean;
  created_at: string | null;
}

export interface AiIntakePhase {
  phase: string;
  duration: string;
  deliverable: string;
}

export interface AiPricingLineItem {
  label: string;
  usd: number;
  kind: 'base' | 'feature' | 'integration';
}

export interface AiPricingEstimate {
  ready: boolean;
  category?: string | null;
  min_usd: number | null;
  max_usd: number | null;
  min_bdt: number | null;
  max_bdt: number | null;
  formatted_usd: string | null;
  formatted_bdt: string | null;
  weeks_min: number | null;
  weeks_max: number | null;
  formatted_timeline: string | null;
  confidence: 'none' | 'indicative' | 'medium' | 'high';
  line_items: AiPricingLineItem[];
  multiplier_notes: string[];
}

export interface AiAttachmentItem {
  public_id: string;
  original_name: string;
  detected_mime: string;
  extension: string;
  size_bytes: number;
  sha256_short: string;
  has_extracted_text: boolean;
  scan_status: 'clean' | 'quarantined';
  injection_risk_score?: number;
  download_url?: string;
  excerpt?: string | null;
  created_at: string | null;
}

export interface AiKnowledgeEntryItem {
  id: number;
  category:
    | 'faq'
    | 'pricing_rule'
    | 'architecture_pattern'
    | 'objection_handling'
    | 'client_case'
    | 'custom_instruction';
  title: string;
  trigger_keywords: string[];
  content: string;
  source_type: 'manual' | 'self_learned_admin' | 'self_learned_conversation' | 'self_learned_document';
  source_conversation_id: number | null;
  confidence_score: number;
  usage_count: number;
  helpful_votes: number;
  unhelpful_votes: number;
  status: 'approved' | 'pending_review' | 'quarantined';
  risk_score: number;
  approved_at: string | null;
  created_at: string | null;
  updated_at: string | null;
}

export interface AiLearningRunItem {
  id: number;
  trigger_type: string;
  conversations_scanned: number;
  entries_created: number;
  entries_updated: number;
  quarantined_count: number;
  provider_name: string | null;
  model_name: string | null;
  summary: string | null;
  duration_ms: number;
  created_at: string | null;
}

export interface AiBrainOverviewPayload {
  stats: {
    approved_entries: number;
    pending_review: number;
    quarantined_entries: number;
    helpful_votes: number;
    unhelpful_votes: number;
    documents_stored: number;
  };
  categories: string[];
  entries: AiKnowledgeEntryItem[];
  runs: AiLearningRunItem[];
}

export interface AiIntakeData {
  project_category?: string;
  project_title?: string;
  business_goal?: string;
  target_users?: string;
  features?: string[];
  integrations?: string[];
  platform?: string;
  timeline?: string;
  budget_range?: string;
  client_phone?: string;
  expected_scale?: string;
  custom_specifics?: string;
  specifics_confirmed?: boolean;
  document_summary?: string;
  pricing_estimate?: AiPricingEstimate;
  recommended_stack?: string[];
  estimated_phases?: AiIntakePhase[];
  estimated_timeline?: string;
  estimated_range?: string;
  brief_submitted?: boolean;
  inquiry_id?: number;
}

export interface AiIntakeProgress {
  stage: string;
  stage_label: string;
  completed_steps: number;
  total_steps: number;
  percent: number;
  lead_score: number;
  missing_fields: string[];
  proposal_ready: boolean;
  brief_submitted: boolean;
}

export interface AiConversationItem {
  id?: number;
  public_id: string;
  short_ref: string;
  status: 'ai_active' | 'awaiting_handoff_permission' | 'awaiting_permission' | 'human_handoff' | 'resolved' | 'closed';
  mode?: 'general' | 'discovery' | 'intake' | 'support' | 'hiring' | 'handoff';
  locale?: 'en' | 'bn' | 'banglish';
  intake_stage?: string;
  intake_data?: AiIntakeData;
  intake_progress?: AiIntakeProgress;
  pricing_estimate?: AiPricingEstimate;
  attachments?: AiAttachmentItem[];
  attachments_limit?: number;
  lead_score?: number;
  support_topic?: string | null;
  visitor_name: string | null;
  visitor_email: string | null;
  visitor_company: string | null;
  client_phone?: string | null;
  customer_info_completed?: boolean;
  is_authenticated_member?: boolean;
  user_id?: number | null;
  visitor_is_online?: boolean;
  visitor_last_seen_at?: string | null;
  member_orders_count?: number;
  project_type: string | null;
  budget_range?: string | null;
  timeline?: string | null;
  handoff_reason: string | null;
  handoff_approved_at?: string | null;
  contact_inquiry_id?: number | null;
  messages_count?: number;
  last_message_at: string | null;
  messages?: AiMessageItem[];
}

export interface LlmProviderRecord {
  id: number;
  slug: string;
  name: string;
  driver: string;
  model: string;
  recommended_models: string[];
  base_url: string | null;
  has_api_key: boolean;
  requires_api_key: boolean;
  temperature: number;
  max_tokens: number;
  timeout_seconds: number;
  extra_header_keys: string[];
  notes: string | null;
  is_builtin: boolean;
  is_active: boolean;
  is_default: boolean;
  is_configured: boolean;
  readiness_errors: string[];
  sort_order: number;
}

export interface TelegramWebhookInfo {
  ok: boolean;
  url: string;
  pending_update_count: number;
  last_error_message: string | null;
  transport_mode: 'webhook' | 'polling' | string;
  allowed_updates: string[];
}

export interface TelegramMiniAppBootstrapPayload {
  auth_mode: 'telegram_webapp' | 'admin_session' | string;
  admin_name: string;
  bot: {
    enabled: boolean;
    ready: boolean;
    username: string | null;
    admin_chat_id: string | null;
    transport_mode: string;
    mini_app_url: string;
    webhook_url: string;
    webhook_info: TelegramWebhookInfo;
  };
  stats: {
    human_handoffs: number;
    awaiting_permission: number;
    ai_active: number;
    unread_inquiries: number;
    documents_stored: number;
  };
  brain_stats: {
    approved_entries: number;
    pending_review: number;
    quarantined_entries: number;
  };
  conversations: AiConversationItem[];
  brain_entries: AiKnowledgeEntryItem[];
}

export interface AutomationConfigPayload {
  ai_enabled: boolean;
  ai_provider: string;
  ai_provider_name?: string;
  ai_default_provider_id?: number | null;
  ai_model: string | null;
  ai_base_url: string | null;
  ai_has_api_key: boolean;
  ai_playbook: string | null;
  ai_ready: boolean;
  ai_readiness_errors: string[];
  ai_providers: string[];
  ai_drivers?: string[];
  llm_providers?: LlmProviderRecord[];
  telegram_enabled: boolean;
  telegram_has_bot_token: boolean;
  telegram_bot_username: string | null;
  telegram_admin_chat_id: string | null;
  telegram_ready: boolean;
  telegram_readiness_errors: string[];
  telegram_webhook_url: string;
  telegram_mini_app_url?: string;
  telegram_transport_mode?: string;
  telegram_https_ready?: boolean;
  telegram_webhook_info?: TelegramWebhookInfo;
  mcp_public_enabled: boolean;
  mcp_endpoint_url: string;
}

export interface McpToolDescriptor {
  name: string;
  scope?: 'public' | 'admin';
  description: string;
  inputSchema: Record<string, unknown>;
}

export interface RbacMatrixPayload {
  has_custom_rules: boolean;
  groups: Array<{
    key: string;
    label: string;
    permissions: Array<{ value: string; label: string }>;
  }>;
  roles: Array<{
    value: AccountRole;
    label: string;
    description: string;
    users_count: number;
    is_customized: boolean;
    permissions: string[];
    default_permissions: string[];
    locked_permissions: string[];
  }>;
}

export type ReviewServiceCategory =
  | 'architecture'
  | 'custom_build'
  | 'marketplace_package'
  | 'security_audit'
  | 'consultation'
  | 'support';

export interface CustomerReviewSummary {
  total_reviews: number;
  verified_count: number;
  average_rating: number;
  recommend_rate: number;
  sub_ratings: {
    quality: number | null;
    communication: number | null;
    timeliness: number | null;
  };
  distribution: Record<string, number>;
  category_counts: Record<string, number>;
}

export interface CustomerReviewItem {
  public_id: string;
  reviewer_name: string;
  reviewer_initials: string;
  reviewer_role: string | null;
  reviewer_company: string | null;
  reviewer_location: string | null;
  service_category: ReviewServiceCategory;
  service_category_label: string;
  project_title: string | null;
  outcome_highlight: string | null;
  rating: number;
  quality_rating: number | null;
  communication_rating: number | null;
  timeliness_rating: number | null;
  would_recommend: boolean;
  headline: string;
  body: string;
  source: 'web' | 'order' | 'ai_chat' | 'invite' | 'admin' | string;
  is_verified: boolean;
  verification_label: string | null;
  is_featured: boolean;
  helpful_count: number;
  viewer_voted: boolean;
  admin_reply: string | null;
  admin_replied_at: string | null;
  product: { id: number; name: string; slug: string } | null;
  published_at: string | null;
}

export interface AdminCustomerReviewItem extends CustomerReviewItem {
  id: number;
  status: 'pending' | 'approved' | 'rejected' | 'hidden';
  reviewer_email: string | null;
  user_id: number | null;
  order_id: number | null;
  order_number: string | null;
  ai_conversation_id: number | null;
  review_invite_id: number | null;
  moderation_note: string | null;
  moderated_at: string | null;
  created_at: string | null;
}

export interface ReviewInvitePublicInfo {
  client_name: string;
  client_company: string | null;
  client_role: string | null;
  service_category: ReviewServiceCategory;
  project_title: string | null;
  product: { id: number; name: string; slug: string } | null;
  auto_approve: boolean;
}

export interface AdminReviewInviteRecord {
  id: number;
  token: string;
  invite_url: string;
  client_name: string;
  client_email: string;
  client_company: string | null;
  client_role: string | null;
  service_category: ReviewServiceCategory;
  service_category_label: string;
  project_title: string | null;
  product_id: number | null;
  auto_approve: boolean;
  status: 'active' | 'completed' | 'expired';
  is_usable: boolean;
  expires_at: string | null;
  used_at: string | null;
  created_at: string | null;
}

export interface UserNotificationItem {
  id: number;
  type:
    | 'chat_message'
    | 'member_chat_joined'
    | 'human_handoff'
    | 'admin_reply'
    | 'new_inquiry'
    | 'new_review'
    | 'new_order'
    | 'payment_verified'
    | 'system'
    | string;
  severity: 'info' | 'success' | 'warning' | 'urgent';
  title: string;
  body: string;
  action_route: string | null;
  action_payload: Record<string, unknown>;
  is_read: boolean;
  read_at: string | null;
  created_at: string | null;
}

export interface UserNotificationsResponse {
  unread_count: number;
  latest_id: number;
  data: UserNotificationItem[];
}
