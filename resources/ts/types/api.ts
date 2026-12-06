export type AccountRole = 'user' | 'seller' | 'admin';

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  initials: string;
  role: AccountRole;
  role_label: string;
  email_verified: boolean;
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
}

export interface BootstrapPayload {
  site: SiteConfig;
  user: AuthUser | null;
  cart_count: number;
  enabled_gateways_count: number;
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
  status: 'draft' | 'published' | 'archived';
  status_label: string;
  reading_time: number;
  word_count: number;
  view_count: number;
  is_featured: boolean;
  published_at: string | null;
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
  description: string;
  description_html: string;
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
  engineering_standards: Array<{ label: string; value: string; detail: string }>;
  expertise: Array<{ title: string; domain: string; description: string; icon: string; tags: string[] }>;
  projects: Array<{
    name: string;
    role: string;
    metric: string;
    scale: string;
    summary: string;
    outcome: string;
    architecture_notes: string;
    stack: string[];
    url: string | null;
  }>;
  experience: Array<{
    company: string;
    period: string;
    roles: Array<{
      title: string;
      period: string;
      highlights: Array<{ text: string; stack: string[] }>;
    }>;
  }>;
  stats: Array<{ label: string; value: string }>;
  featured_posts: PostSummary[];
  featured_products: Product[];
}

export interface ContactInquiryRecord {
  id: number;
  name: string;
  email: string;
  company: string | null;
  type: string;
  type_label: string;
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
  created_at: string | null;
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
}

export interface WorkspaceOverviewPayload {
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
      unread_inquiries: number;
      cv_downloads: number;
      php_version: string;
      laravel_version: string;
    };
  } | null;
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
