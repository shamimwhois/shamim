package com.shamimstack.devfolio.core.model

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class HealthResponseDto(
    val status: String = "ok",
    @SerialName("api_version") val apiVersion: String = "v1",
    @SerialName("php_version") val phpVersion: String = "",
    @SerialName("laravel_version") val laravelVersion: String = "",
    val timestamp: String? = null,
)

@Serializable
data class MobileConfigResponse(
    val app: MobileAppMeta = MobileAppMeta(),
    val theme: MobileThemeMeta = MobileThemeMeta(),
    val features: MobileFeaturesMeta = MobileFeaturesMeta(),
)

@Serializable
data class MobileAppMeta(
    val name: String = "ShamimStack",
    @SerialName("brand_mark") val brandMark: String = "shamim",
    @SerialName("site_url") val siteUrl: String = "https://www.shamimstack.com",
    @SerialName("api_base_url") val apiBaseUrl: String = "https://www.shamimstack.com/api/v1",
    @SerialName("api_version") val apiVersion: String = "v1",
    @SerialName("server_version") val serverVersion: String = "4.5.0",
    @SerialName("privacy_policy_url") val privacyPolicyUrl: String = "https://www.shamimstack.com/privacy",
    @SerialName("signing_cert_sha256") val signingCertSha256: String = "",
    val currency: String = "USD",
)

@Serializable
data class MobileThemeMeta(
    val preset: String = "autonomous-emerald",
    val radius: String = "balanced",
    @SerialName("layout_preset") val layoutPreset: String = "patch-bay-studio",
)

@Serializable
data class MobileFeaturesMeta(
    @SerialName("ai_ready") val aiReady: Boolean = false,
    @SerialName("telegram_ready") val telegramReady: Boolean = false,
    @SerialName("enabled_gateways_count") val enabledGatewaysCount: Int = 0,
    @SerialName("enabled_gateway_drivers") val enabledGatewayDrivers: List<String> = emptyList(),
    @SerialName("reviews_average") val reviewsAverage: Double = 0.0,
    @SerialName("reviews_count") val reviewsCount: Int = 0,
)

@Serializable
data class AuthUserDto(
    val id: Int,
    val name: String,
    val email: String,
    val initials: String = "U",
    val role: String = "user",
    @SerialName("role_label") val roleLabel: String = "Client",
    val permissions: List<String> = emptyList(),
) {
    fun hasPermission(perm: String): Boolean =
        permissions.contains(perm) || (permissions.isEmpty() && role == "admin")

    fun hasAnyPermission(vararg perms: String): Boolean = perms.any { hasPermission(it) }

    val isAdmin: Boolean get() = role == "admin" || hasPermission("admin:access")
    val isSeller: Boolean get() = role == "seller" || (!isAdmin && hasPermission("product:create"))
    val isClient: Boolean get() = !isAdmin && !isSeller

    // Fine-grained RBAC capability helpers synchronized with Laravel AccountPermission
    val canCreatePost: Boolean get() = hasAnyPermission("post:create", "post:update-any")
    val canPublishPost: Boolean get() = hasPermission("post:publish")
    val canFeaturePost: Boolean get() = hasPermission("post:feature")
    val canUpdateAnyPost: Boolean get() = hasPermission("post:update-any")
    val canDeletePost: Boolean get() = hasAnyPermission("post:delete-own", "post:delete-any")
    val canManageTaxonomy: Boolean get() = hasPermission("taxonomy:manage")
    val canModerateComments: Boolean get() = hasPermission("comment:moderate")

    val canCreateProduct: Boolean get() = hasPermission("product:create")
    val canManageAnyProduct: Boolean get() = hasAnyPermission("product:manage-any", "product:review")
    val canReviewProducts: Boolean get() = hasPermission("product:review")
    val canAccessStoreStudio: Boolean get() = hasAnyPermission("product:create", "product:manage-any", "product:review")

    val canViewAllSales: Boolean get() = hasPermission("sale:view-any")
    val canManageOrders: Boolean get() = hasPermission("order:manage")
    val canProcessRefunds: Boolean get() = hasPermission("refund:process")
    val canConfigurePayments: Boolean get() = hasPermission("payment:configure")

    val canManageUsers: Boolean get() = hasPermission("user:manage")
    val canManageRoles: Boolean get() = hasPermission("role:manage")
    val canManageInquiries: Boolean get() = hasPermission("inquiry:manage")
    val canManageSettings: Boolean get() = hasPermission("settings:manage")
    val canViewAuditLogs: Boolean get() = hasAnyPermission("user:manage", "role:manage", "settings:manage")

    val displayRoleLabel: String get() = when {
        isAdmin -> "Admin"
        isSeller -> "Seller"
        else -> "Client"
    }
}

@Serializable
data class AuthResponseDto(
    val message: String = "",
    val user: AuthUserDto? = null,
    val token: String? = null,
)

@Serializable
data class BootstrapResponseDto(
    val user: AuthUserDto? = null,
    @SerialName("cart_count") val cartCount: Int = 0,
    @SerialName("enabled_gateways_count") val enabledGatewaysCount: Int = 0,
)

@Serializable
data class AuthorDto(
    val name: String = "Md. Shamim Hossain",
    val role: String = "Principal Laravel Architect",
    val tagline: String = "",
    val bio: String = "",
    val location: String = "",
    @SerialName("availability_text") val availabilityText: String = "",
    @SerialName("response_sla") val responseSla: String = "",
    @SerialName("years_of_experience") val yearsOfExperience: Int = 15,
)

@Serializable
data class StatItemDto(
    val label: String = "",
    val value: String = "",
)

@Serializable
data class ProjectDto(
    val id: Int = 0,
    val name: String = "",
    val role: String = "",
    val metric: String = "",
    val scale: String = "",
    val summary: String = "",
    val outcome: String = "",
    val stack: List<String> = emptyList(),
    @SerialName("repo_url") val repoUrl: String? = null,
    @SerialName("live_url") val liveUrl: String? = null,
    @SerialName("is_featured") val isFeatured: Boolean = false,
)

@Serializable
data class CapabilityDto(
    val title: String = "",
    val domain: String = "",
    val description: String = "",
    val tags: List<String> = emptyList(),
)

@Serializable
data class HighlightDto(
    val title: String = "",
    val summary: String? = null,
    val badge: String? = null,
    val metric: String? = null,
)

@Serializable
data class ReviewSubRatingsDto(
    val quality: Double? = null,
    val communication: Double? = null,
    val timeliness: Double? = null,
)

@Serializable
data class CustomerReviewSummaryDto(
    @SerialName("total_reviews") val totalReviews: Int = 0,
    @SerialName("verified_count") val verifiedCount: Int = 0,
    @SerialName("average_rating") val averageRating: Double = 0.0,
    @SerialName("recommend_rate") val recommendRate: Int = 0,
    @SerialName("sub_ratings") val subRatings: ReviewSubRatingsDto = ReviewSubRatingsDto(),
    val distribution: Map<String, Int> = emptyMap(),
)

@Serializable
data class ReviewProductRefDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
)

@Serializable
data class CustomerReviewDto(
    @SerialName("public_id") val publicId: String = "",
    @SerialName("reviewer_name") val reviewerName: String = "",
    @SerialName("reviewer_initials") val reviewerInitials: String = "CL",
    @SerialName("reviewer_role") val reviewerRole: String? = null,
    @SerialName("reviewer_company") val reviewerCompany: String? = null,
    @SerialName("reviewer_location") val reviewerLocation: String? = null,
    @SerialName("service_category") val serviceCategory: String = "custom_build",
    @SerialName("service_category_label") val serviceCategoryLabel: String = "Client Engagement",
    @SerialName("project_title") val projectTitle: String? = null,
    @SerialName("outcome_highlight") val outcomeHighlight: String? = null,
    val rating: Int = 5,
    @SerialName("quality_rating") val qualityRating: Int? = null,
    @SerialName("communication_rating") val communicationRating: Int? = null,
    @SerialName("timeliness_rating") val timelinessRating: Int? = null,
    @SerialName("would_recommend") val wouldRecommend: Boolean = true,
    val headline: String = "",
    val body: String = "",
    val source: String = "web",
    @SerialName("is_verified") val isVerified: Boolean = false,
    @SerialName("verification_label") val verificationLabel: String? = null,
    @SerialName("is_featured") val isFeatured: Boolean = false,
    @SerialName("helpful_count") val helpfulCount: Int = 0,
    @SerialName("viewer_voted") val viewerVoted: Boolean = false,
    @SerialName("admin_reply") val adminReply: String? = null,
    @SerialName("published_at") val publishedAt: String? = null,
    val product: ReviewProductRefDto? = null,
)

@Serializable
data class HiringRoleDto(
    val value: String = "",
    val label: String = "",
    @SerialName("label_bn") val labelBn: String = "",
    val track: String = "",
    val summary: String = "",
    val skills: List<String> = emptyList(),
    @SerialName("default_subject") val defaultSubject: String = "",
)

@Serializable
data class EngagementModelDto(
    val value: String = "",
    val label: String = "",
    @SerialName("label_bn") val labelBn: String = "",
)

@Serializable
data class PortfolioResponseDto(
    val author: AuthorDto = AuthorDto(),
    val stats: List<StatItemDto> = emptyList(),
    @SerialName("why_hire_me") val whyHireMe: List<HighlightDto> = emptyList(),
    val projects: List<ProjectDto> = emptyList(),
    val expertise: List<CapabilityDto> = emptyList(),
    @SerialName("reviews_summary") val reviewsSummary: CustomerReviewSummaryDto = CustomerReviewSummaryDto(),
    @SerialName("featured_reviews") val featuredReviews: List<CustomerReviewDto> = emptyList(),
    @SerialName("featured_products") val featuredProducts: List<ProductDto> = emptyList(),
    @SerialName("featured_posts") val featuredPosts: List<PostDto> = emptyList(),
    @SerialName("hiring_roles") val hiringRoles: List<HiringRoleDto> = emptyList(),
    @SerialName("engagement_models") val engagementModels: List<EngagementModelDto> = emptyList(),
)

@Serializable
data class ReviewsListResponseDto(
    val summary: CustomerReviewSummaryDto = CustomerReviewSummaryDto(),
    val data: List<CustomerReviewDto> = emptyList(),
)

@Serializable
data class HelpfulVoteResponseDto(
    @SerialName("public_id") val publicId: String = "",
    @SerialName("helpful_count") val helpfulCount: Int = 0,
    @SerialName("viewer_voted") val viewerVoted: Boolean = false,
)

@Serializable
data class ReviewSubmitResponseDto(
    val message: String = "",
    val published: Boolean = false,
    val review: CustomerReviewDto? = null,
)

@Serializable
data class ProductCategoryDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    val description: String? = null,
    @SerialName("products_count") val productsCount: Int = 0,
)

@Serializable
data class ProductDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    val tagline: String = "",
    val description: String? = null,
    @SerialName("formatted_price") val formattedPrice: String = "$0",
    @SerialName("price_cents") val priceCents: Int = 0,
    @SerialName("is_free") val isFree: Boolean = false,
    val currency: String = "USD",
    @SerialName("license_label") val licenseLabel: String = "Commercial",
    val version: String = "1.0.0",
    @SerialName("composer_package") val composerPackage: String? = null,
    val features: List<String> = emptyList(),
    val requirements: List<String> = emptyList(),
    val owned: Boolean = false,
    @SerialName("downloads_count") val downloadsCount: Int = 0,
    val category: ProductCategoryDto? = null,
)

@Serializable
data class ProductsListResponseDto(
    val data: List<ProductDto> = emptyList(),
    val categories: List<ProductCategoryDto> = emptyList(),
)

@Serializable
data class PublicGatewayDto(
    val driver: String = "",
    @SerialName("display_name") val displayName: String = "",
    val description: String? = null,
    val mode: String = "live",
    @SerialName("supported_currencies") val supportedCurrencies: List<String> = emptyList(),
    val instructions: String? = null,
    @SerialName("account_details") val accountDetails: String? = null,
    @SerialName("supported_assets") val supportedAssets: String? = null,
    @SerialName("accepted_coins") val acceptedCoins: List<String> = emptyList(),
    @SerialName("default_coin") val defaultCoin: String? = null,
    @SerialName("requires_manual_reference") val requiresManualReference: Boolean = false,
)

@Serializable
data class ProductDetailResponseDto(
    val product: ProductDto = ProductDto(),
    @SerialName("available_gateways") val availableGateways: List<PublicGatewayDto> = emptyList(),
    @SerialName("reviews_summary") val reviewsSummary: CustomerReviewSummaryDto = CustomerReviewSummaryDto(),
    val reviews: List<CustomerReviewDto> = emptyList(),
)

@Serializable
data class OrderItemDto(
    val id: Int = 0,
    @SerialName("product_id") val productId: Int? = null,
    @SerialName("product_name") val productName: String = "",
    @SerialName("product_version") val productVersion: String = "1.0",
    @SerialName("formatted_line_total") val formattedLineTotal: String = "",
)

@Serializable
data class EntitlementDto(
    val id: Int = 0,
    @SerialName("product_name") val productName: String = "",
    @SerialName("license_key") val licenseKey: String = "",
    val status: String = "active",
    @SerialName("download_url") val downloadUrl: String = "",
)

@Serializable
data class OrderDto(
    val id: Int = 0,
    @SerialName("order_number") val orderNumber: String = "",
    @SerialName("invoice_number") val invoiceNumber: String = "",
    val status: String = "pending",
    @SerialName("status_label") val statusLabel: String = "Pending",
    val currency: String = "USD",
    @SerialName("formatted_total") val formattedTotal: String = "$0.00",
    @SerialName("is_paid") val isPaid: Boolean = false,
    @SerialName("is_payable") val isPayable: Boolean = false,
    @SerialName("invoice_url") val invoiceUrl: String = "",
    @SerialName("created_at") val createdAt: String? = null,
    val items: List<OrderItemDto> = emptyList(),
    val entitlements: List<EntitlementDto> = emptyList(),
)

@Serializable
data class OrdersListResponseDto(
    val data: List<OrderDto> = emptyList(),
)

@Serializable
data class CreateOrderResponseDto(
    val message: String = "",
    val order: OrderDto = OrderDto(),
)

@Serializable
data class OrderDetailResponseDto(
    val order: OrderDto = OrderDto(),
    @SerialName("available_gateways") val availableGateways: List<PublicGatewayDto> = emptyList(),
)

@Serializable
data class PayInitiationResponseDto(
    val message: String? = null,
    @SerialName("redirect_url") val redirectUrl: String? = null,
    @SerialName("awaiting_manual_review") val awaitingManualReview: Boolean = false,
    val order: OrderDto = OrderDto(),
)

@Serializable
data class PostCategoryDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    val description: String? = null,
    @SerialName("posts_count") val postsCount: Int = 0,
)

@Serializable
data class PostTagDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    @SerialName("posts_count") val postsCount: Int = 0,
)

@Serializable
data class PostAuthorDto(
    val id: Int = 0,
    val name: String = "",
    val initials: String = "S",
)

@Serializable
data class PostCommentDto(
    val id: Int = 0,
    @SerialName("post_id") val postId: Int = 0,
    @SerialName("post_title") val postTitle: String? = null,
    @SerialName("post_slug") val postSlug: String? = null,
    @SerialName("author_name") val authorName: String = "Member",
    @SerialName("author_initials") val authorInitials: String = "M",
    val body: String = "",
    val status: String = "approved",
    @SerialName("status_label") val statusLabel: String = "Approved",
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class PostCommentCreateResponseDto(
    val message: String = "",
    val comment: PostCommentDto = PostCommentDto(),
)

@Serializable
data class PostFacetsDto(
    val categories: List<PostCategoryDto> = emptyList(),
    val tags: List<PostTagDto> = emptyList(),
)

@Serializable
data class PostDto(
    val id: Int = 0,
    val title: String = "",
    val slug: String = "",
    val excerpt: String? = null,
    @SerialName("reading_time") val readingTime: Int = 3,
    @SerialName("view_count") val viewCount: Int = 0,
    @SerialName("is_featured") val isFeatured: Boolean = false,
    @SerialName("published_at") val publishedAt: String? = null,
    val author: PostAuthorDto? = null,
    val category: PostCategoryDto? = null,
    val tags: List<PostTagDto> = emptyList(),
    val body: String? = null,
    @SerialName("body_html") val bodyHtml: String? = null,
)

@Serializable
data class PostsListResponseDto(
    val data: List<PostDto> = emptyList(),
    val facets: PostFacetsDto = PostFacetsDto(),
)

@Serializable
data class PostDetailResponseDto(
    val post: PostDto = PostDto(),
    val comments: List<PostCommentDto> = emptyList(),
    val related: List<PostDto> = emptyList(),
)

@Serializable
data class AiPricingEstimateDto(
    val ready: Boolean = false,
    @SerialName("formatted_usd") val formattedUsd: String? = null,
    @SerialName("formatted_bdt") val formattedBdt: String? = null,
    @SerialName("formatted_timeline") val formattedTimeline: String? = null,
    val tier: String? = null,
)

@Serializable
data class AiAttachmentDto(
    @SerialName("public_id") val publicId: String = "",
    @SerialName("original_name") val originalName: String = "",
    @SerialName("size_bytes") val sizeBytes: Int = 0,
    @SerialName("scan_status") val scanStatus: String = "clean",
)

@Serializable
data class AiIntakeProgressDto(
    val percent: Int = 0,
    @SerialName("stage_label") val stageLabel: String = "Discovery",
    @SerialName("lead_score") val leadScore: Int = 0,
)

@Serializable
data class AiMessageDto(
    val id: Int = 0,
    @SerialName("sender_type") val sender: String = "ai_agent",
    @SerialName("sender_name") val senderName: String? = null,
    val body: String = "",
    val feedback: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val isVisitor: Boolean get() = sender == "visitor"
    val isAi: Boolean get() = sender == "ai_agent" || sender == "assistant"
    val isHumanAdmin: Boolean get() = sender == "human_admin" || sender == "admin" || sender == "human"
    val isSystem: Boolean get() = sender == "system"
}

@Serializable
data class AiConversationDto(
    @SerialName("public_id") val publicId: String = "",
    @SerialName("short_ref") val shortRef: String = "",
    val status: String = "ai_active",
    val locale: String = "en",
    @SerialName("visitor_name") val visitorName: String? = null,
    @SerialName("visitor_email") val visitorEmail: String? = null,
    @SerialName("visitor_company") val visitorCompany: String? = null,
    @SerialName("client_phone") val clientPhone: String? = null,
    @SerialName("customer_info_completed") val customerInfoCompleted: Boolean = false,
    @SerialName("is_authenticated_member") val isAuthenticatedMember: Boolean = false,
    @SerialName("user_id") val userId: Int? = null,
    @SerialName("visitor_is_online") val visitorIsOnline: Boolean = false,
    @SerialName("visitor_last_seen_at") val visitorLastSeenAt: String? = null,
    @SerialName("project_type") val projectType: String? = null,
    @SerialName("pricing_estimate") val pricingEstimate: AiPricingEstimateDto? = null,
    @SerialName("intake_progress") val intakeProgress: AiIntakeProgressDto? = null,
    val attachments: List<AiAttachmentDto> = emptyList(),
    @SerialName("messages_count") val messagesCount: Int = 0,
    val messages: List<AiMessageDto> = emptyList(),
)

@Serializable
data class AssistantPresenceResponseDto(
    @SerialName("visitor_is_online") val visitorIsOnline: Boolean = false,
    @SerialName("visitor_last_seen_at") val visitorLastSeenAt: String? = null,
    @SerialName("telegram_notified") val telegramNotified: Boolean = false,
)

@Serializable
data class AssistantIntakeResponseDto(
    val conversation: AiConversationDto = AiConversationDto(),
    @SerialName("system_message") val systemMessage: AiMessageDto? = null,
)

@Serializable
data class AssistantCreateResponseDto(
    @SerialName("session_token") val sessionToken: String = "",
    val conversation: AiConversationDto = AiConversationDto(),
    val messages: List<AiMessageDto> = emptyList(),
)

@Serializable
data class AssistantShowResponseDto(
    val conversation: AiConversationDto = AiConversationDto(),
    val messages: List<AiMessageDto> = emptyList(),
)

@Serializable
data class AssistantSendResponseDto(
    val conversation: AiConversationDto = AiConversationDto(),
    @SerialName("visitor_message") val visitorMessage: AiMessageDto? = null,
    @SerialName("reply_message") val replyMessage: AiMessageDto? = null,
    @SerialName("suggested_actions") val suggestedActions: List<String> = emptyList(),
    val message: String? = null,
)

@Serializable
data class AssistantHandoffResponseDto(
    val conversation: AiConversationDto = AiConversationDto(),
    @SerialName("system_message") val systemMessage: AiMessageDto? = null,
    @SerialName("telegram_delivered") val telegramDelivered: Boolean = false,
)

@Serializable
data class PersonalMetricsDto(
    @SerialName("total_posts") val totalPosts: Int = 0,
    @SerialName("published_posts") val publishedPosts: Int = 0,
    @SerialName("draft_posts") val draftPosts: Int = 0,
    @SerialName("total_views") val totalViews: Int = 0,
    @SerialName("buyer_orders") val buyerOrders: Int = 0,
    @SerialName("active_licenses") val activeLicenses: Int = 0,
)

@Serializable
data class PersonalOverviewDto(
    val metrics: PersonalMetricsDto = PersonalMetricsDto(),
)

@Serializable
data class SellerMetricsDto(
    @SerialName("total_products") val totalProducts: Int = 0,
    @SerialName("published_products") val publishedProducts: Int = 0,
    @SerialName("pending_review_products") val pendingReviewProducts: Int = 0,
    @SerialName("total_sales") val totalSales: Int = 0,
    @SerialName("gross_cents") val grossCents: Int = 0,
    @SerialName("formatted_gross") val formattedGross: String = "$0.00",
    @SerialName("commission_cents") val commissionCents: Int = 0,
    @SerialName("formatted_commission") val formattedCommission: String = "$0.00",
    @SerialName("net_cents") val netCents: Int = 0,
    @SerialName("formatted_net") val formattedNet: String = "$0.00",
)

@Serializable
data class SellerOverviewDto(
    val scope: String = "seller",
    val metrics: SellerMetricsDto = SellerMetricsDto(),
)

@Serializable
data class SellerProductOwnerDto(
    val id: Int = 0,
    val name: String = "",
    val initials: String = "S",
)

@Serializable
data class SellerProductDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    val tagline: String = "",
    @SerialName("pricing_model") val pricingModel: String = "one_time",
    @SerialName("price_cents") val priceCents: Int = 0,
    @SerialName("formatted_price") val formattedPrice: String = "$0.00",
    @SerialName("is_free") val isFree: Boolean = false,
    val currency: String = "USD",
    @SerialName("license_type") val licenseType: String = "commercial",
    @SerialName("license_label") val licenseLabel: String = "Commercial",
    val version: String = "1.0.0",
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "Draft",
    @SerialName("review_notes") val reviewNotes: String? = null,
    @SerialName("sales_count") val salesCount: Int = 0,
    @SerialName("downloads_count") val downloadsCount: Int = 0,
    val category: ProductCategoryDto? = null,
    val seller: SellerProductOwnerDto? = null,
)

@Serializable
data class SellerProductsResponseDto(
    val data: List<SellerProductDto> = emptyList(),
    @SerialName("pending_review_count") val pendingReviewCount: Int = 0,
    val categories: List<ProductCategoryDto> = emptyList(),
)

@Serializable
data class SellerProductMutationResponseDto(
    val message: String = "",
    val product: SellerProductDto = SellerProductDto(),
)

@Serializable
data class DashboardPostDto(
    val id: Int = 0,
    val title: String = "",
    val slug: String = "",
    val excerpt: String? = null,
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "Draft",
    @SerialName("reading_time") val readingTime: Int = 3,
    @SerialName("word_count") val wordCount: Int = 0,
    @SerialName("view_count") val viewCount: Int = 0,
    @SerialName("is_featured") val isFeatured: Boolean = false,
    @SerialName("published_at") val publishedAt: String? = null,
    @SerialName("updated_at") val updatedAt: String? = null,
    @SerialName("deleted_at") val deletedAt: String? = null,
    val author: PostAuthorDto? = null,
    val category: PostCategoryDto? = null,
    val tags: List<PostTagDto> = emptyList(),
    val body: String? = null,
    @SerialName("category_id") val categoryId: Int? = null,
    @SerialName("tag_ids") val tagIds: List<Int> = emptyList(),
)

@Serializable
data class DashboardPostsResponseDto(
    val data: List<DashboardPostDto> = emptyList(),
    @SerialName("trashed_count") val trashedCount: Int = 0,
)

@Serializable
data class DashboardPostDetailResponseDto(
    val post: DashboardPostDto = DashboardPostDto(),
)

@Serializable
data class DashboardPostMutationResponseDto(
    val message: String = "",
    val post: DashboardPostDto = DashboardPostDto(),
)

@Serializable
data class TaxonomyResponseDto(
    val categories: List<PostCategoryDto> = emptyList(),
    val tags: List<PostTagDto> = emptyList(),
    @SerialName("product_categories") val productCategories: List<ProductCategoryDto> = emptyList(),
)

@Serializable
data class CategoryMutationResponseDto(
    val message: String = "",
    val category: PostCategoryDto = PostCategoryDto(),
)

@Serializable
data class TagMutationResponseDto(
    val message: String = "",
    val tag: PostTagDto = PostTagDto(),
)

@Serializable
data class ProductCategoryMutationResponseDto(
    val message: String = "",
    @SerialName("product_category") val productCategory: ProductCategoryDto = ProductCategoryDto(),
)

@Serializable
data class ModerationCommentsResponseDto(
    val data: List<PostCommentDto> = emptyList(),
)

@Serializable
data class EditorAiCapabilitiesDto(
    val configured: Boolean = false,
    val images: Boolean = false,
)

@Serializable
data class EditorAiGenerateResponseDto(
    val draft: String = "",
    val category: String = "",
)

@Serializable
data class AdminUserDto(
    val id: Int = 0,
    val name: String = "",
    val email: String = "",
    val initials: String = "U",
    val role: String = "user",
    @SerialName("role_label") val roleLabel: String = "User",
    val suspended: Boolean = false,
    @SerialName("posts_count") val postsCount: Int = 0,
    @SerialName("products_count") val productsCount: Int = 0,
    @SerialName("orders_count") val ordersCount: Int = 0,
)

@Serializable
data class AdminUsersResponseDto(
    val data: List<AdminUserDto> = emptyList(),
)

@Serializable
data class AdminInquiryDto(
    val id: Int = 0,
    val name: String = "",
    val email: String = "",
    val company: String? = null,
    val type: String = "consulting",
    @SerialName("type_label") val typeLabel: String = "Consulting",
    @SerialName("hiring_role") val hiringRole: String? = null,
    @SerialName("hiring_role_label") val hiringRoleLabel: String? = null,
    @SerialName("engagement_model") val engagementModel: String? = null,
    @SerialName("engagement_model_label") val engagementModelLabel: String? = null,
    val subject: String = "",
    val message: String = "",
    val status: String = "new",
    @SerialName("status_label") val statusLabel: String = "New",
    @SerialName("admin_notes") val adminNotes: String? = null,
)

@Serializable
data class AdminInquiriesResponseDto(
    val data: List<AdminInquiryDto> = emptyList(),
)

@Serializable
data class MobileDeviceDto(
    val id: Int = 0,
    val platform: String = "android",
    @SerialName("device_name") val deviceName: String = "",
    @SerialName("app_version") val appVersion: String = "1.0.0",
    @SerialName("last_seen_at") val lastSeenAt: String? = null,
)

@Serializable
data class MobileDevicesResponseDto(
    @SerialName("devices") val devices: List<MobileDeviceDto> = emptyList(),
)

@Serializable
data class ProfileUpdateResponseDto(
    val message: String = "",
    val user: AuthUserDto? = null,
)

@Serializable
data class PlatformMetricsDto(
    @SerialName("total_users") val totalUsers: Int = 0,
    @SerialName("users_by_role") val usersByRole: Map<String, Int> = emptyMap(),
    @SerialName("published_posts") val publishedPosts: Int = 0,
    @SerialName("total_products") val totalProducts: Int = 0,
    @SerialName("paid_orders") val paidOrders: Int = 0,
    @SerialName("total_orders") val totalOrders: Int = 0,
    @SerialName("formatted_revenue") val formattedRevenue: String = "$0.00",
    @SerialName("enabled_gateways") val enabledGateways: Int = 0,
    @SerialName("total_gateways") val totalGateways: Int = 7,
    @SerialName("unread_inquiries") val unreadInquiries: Int = 0,
    @SerialName("pending_customer_reviews") val pendingCustomerReviews: Int = 0,
    @SerialName("approved_customer_reviews") val approvedCustomerReviews: Int = 0,
    @SerialName("average_customer_rating") val averageCustomerRating: Double = 0.0,
    @SerialName("active_handoffs") val activeHandoffs: Int = 0,
)

@Serializable
data class PlatformOverviewDto(
    val metrics: PlatformMetricsDto = PlatformMetricsDto(),
)

@Serializable
data class WorkspaceOverviewResponseDto(
    val personal: PersonalOverviewDto? = null,
    val commerce: SellerOverviewDto? = null,
    val platform: PlatformOverviewDto? = null,
)

@Serializable
data class AdminCustomerReviewDto(
    val id: Int = 0,
    @SerialName("public_id") val publicId: String = "",
    @SerialName("reviewer_name") val reviewerName: String = "",
    @SerialName("reviewer_email") val reviewerEmail: String? = null,
    @SerialName("reviewer_company") val reviewerCompany: String? = null,
    @SerialName("service_category_label") val serviceCategoryLabel: String = "",
    val rating: Int = 5,
    val headline: String = "",
    val body: String = "",
    val status: String = "pending",
    val source: String = "web",
    @SerialName("is_verified") val isVerified: Boolean = false,
    @SerialName("is_featured") val isFeatured: Boolean = false,
    @SerialName("admin_reply") val adminReply: String? = null,
)

@Serializable
data class AdminReviewCountsDto(
    val all: Int = 0,
    val pending: Int = 0,
    val approved: Int = 0,
    val featured: Int = 0,
    @SerialName("active_invites") val activeInvites: Int = 0,
)

@Serializable
data class AdminReviewsResponseDto(
    val summary: CustomerReviewSummaryDto = CustomerReviewSummaryDto(),
    val counts: AdminReviewCountsDto = AdminReviewCountsDto(),
    val data: List<AdminCustomerReviewDto> = emptyList(),
)

@Serializable
data class AdminReviewInviteDto(
    val id: Int = 0,
    val token: String = "",
    @SerialName("invite_url") val inviteUrl: String = "",
    @SerialName("client_name") val clientName: String = "",
    @SerialName("client_email") val clientEmail: String = "",
    @SerialName("project_title") val projectTitle: String? = null,
    val status: String = "active",
)

@Serializable
data class AdminCreateInviteResponseDto(
    val message: String = "",
    val invite: AdminReviewInviteDto = AdminReviewInviteDto(),
)

@Serializable
data class AdminInvitesListResponseDto(
    val data: List<AdminReviewInviteDto> = emptyList(),
)

@Serializable
data class AdminConversationsResponseDto(
    val data: List<AiConversationDto> = emptyList(),
)

@Serializable
data class AdminGatewayDto(
    val driver: String = "",
    @SerialName("display_name") val displayName: String = "",
    val description: String? = null,
    @SerialName("is_enabled") val isEnabled: Boolean = false,
    val mode: String = "live",
    @SerialName("is_ready") val isReady: Boolean = false,
    @SerialName("supported_currencies") val supportedCurrencies: List<String> = emptyList(),
    @SerialName("readiness_errors") val readinessErrors: List<String> = emptyList(),
    @SerialName("webhook_url") val webhookUrl: String? = null,
)

@Serializable
data class AdminPaymentsResponseDto(
    val gateways: List<AdminGatewayDto> = emptyList(),
)

@Serializable
data class SimpleMessageResponseDto(
    val message: String = "",
)

@Serializable
data class UserNotificationDto(
    val id: Int = 0,
    val type: String = "system",
    val severity: String = "info",
    val title: String = "",
    val body: String = "",
    @SerialName("action_route") val actionRoute: String? = null,
    @SerialName("action_payload") val actionPayload: Map<String, kotlinx.serialization.json.JsonElement> = emptyMap(),
    @SerialName("is_read") val isRead: Boolean = false,
    @SerialName("read_at") val readAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    fun payloadString(key: String): String? {
        val raw = actionPayload[key] as? kotlinx.serialization.json.JsonPrimitive ?: return null
        return raw.content.takeIf { it.isNotBlank() && it != "null" }
    }
}

@Serializable
data class NotificationsResponseDto(
    @SerialName("unread_count") val unreadCount: Int = 0,
    @SerialName("latest_id") val latestId: Int = 0,
    val data: List<UserNotificationDto> = emptyList(),
)

// --- Account Security: Personal Access Tokens ---

@Serializable
data class ApiTokenDto(
    val id: Int = 0,
    val name: String = "",
    val abilities: List<String> = emptyList(),
    @SerialName("last_used_at") val lastUsedAt: String? = null,
    @SerialName("expires_at") val expiresAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class ApiTokensResponseDto(
    val tokens: List<ApiTokenDto> = emptyList(),
)

@Serializable
data class CreateApiTokenResponseDto(
    val message: String = "",
    @SerialName("plain_text_token") val plainTextToken: String = "",
    val token: ApiTokenDto = ApiTokenDto(),
)

// --- Admin Portfolio CMS ---

@Serializable
data class PortfolioProfileCmsDto(
    val id: Int = 0,
    val name: String = "",
    @SerialName("short_name") val shortName: String = "",
    val role: String = "",
    val tagline: String = "",
    val location: String = "",
    @SerialName("years_of_experience") val yearsOfExperience: Int = 15,
    val bio: String = "",
    @SerialName("long_bio") val longBio: String = "",
    @SerialName("work_preference") val workPreference: String = "",
    val timezone: String = "",
    @SerialName("response_sla") val responseSla: String = "",
    @SerialName("availability_status") val availabilityStatus: String = "open",
    @SerialName("availability_text") val availabilityText: String = "",
    val email: String? = null,
    @SerialName("github_url") val githubUrl: String? = null,
    @SerialName("github_handle") val githubHandle: String? = null,
    @SerialName("linkedin_url") val linkedinUrl: String? = null,
    @SerialName("x_url") val xUrl: String? = null,
    @SerialName("x_handle") val xHandle: String? = null,
)

@Serializable
data class PortfolioProjectCmsDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    val role: String = "",
    val metric: String = "",
    val scale: String = "",
    val summary: String = "",
    val outcome: String = "",
    @SerialName("architecture_notes") val architectureNotes: String? = null,
    val stack: List<String> = emptyList(),
    @SerialName("live_url") val liveUrl: String? = null,
    @SerialName("repo_url") val repoUrl: String? = null,
    @SerialName("is_featured") val isFeatured: Boolean = true,
    @SerialName("is_published") val isPublished: Boolean = true,
    @SerialName("sort_order") val sortOrder: Int = 10,
)

@Serializable
data class PortfolioHighlightCmsDto(
    val id: Int = 0,
    val kind: String = "why_hire",
    val badge: String? = null,
    val title: String = "",
    val subtitle: String? = null,
    val summary: String? = null,
    val details: String? = null,
    val metric: String? = null,
    @SerialName("sort_order") val sortOrder: Int = 10,
    @SerialName("is_published") val isPublished: Boolean = true,
)

@Serializable
data class PortfolioCmsResponseDto(
    val profile: PortfolioProfileCmsDto = PortfolioProfileCmsDto(),
    val projects: List<PortfolioProjectCmsDto> = emptyList(),
    val highlights: List<PortfolioHighlightCmsDto> = emptyList(),
    @SerialName("highlight_kinds") val highlightKinds: List<String> = emptyList(),
)

// --- Admin AI Brain Knowledge Base ---

@Serializable
data class AiBrainStatsDto(
    @SerialName("approved_entries") val approvedEntries: Int = 0,
    @SerialName("pending_review") val pendingReview: Int = 0,
    @SerialName("quarantined_entries") val quarantinedEntries: Int = 0,
    @SerialName("helpful_votes") val helpfulVotes: Int = 0,
    @SerialName("unhelpful_votes") val unhelpfulVotes: Int = 0,
    @SerialName("documents_stored") val documentsStored: Int = 0,
)

@Serializable
data class AiKnowledgeEntryDto(
    val id: Int = 0,
    val category: String = "faq",
    val title: String = "",
    @SerialName("trigger_keywords") val triggerKeywords: List<String> = emptyList(),
    val content: String = "",
    @SerialName("source_type") val sourceType: String = "manual",
    @SerialName("confidence_score") val confidenceScore: Int = 95,
    @SerialName("usage_count") val usageCount: Int = 0,
    val status: String = "approved",
    @SerialName("risk_score") val riskScore: Int = 0,
    @SerialName("updated_at") val updatedAt: String? = null,
)

@Serializable
data class AiBrainOverviewDto(
    val stats: AiBrainStatsDto = AiBrainStatsDto(),
    val categories: List<String> = emptyList(),
    val entries: List<AiKnowledgeEntryDto> = emptyList(),
)

// --- Admin RBAC Permission Matrix ---

@Serializable
data class RbacPermissionItemDto(
    val value: String = "",
    val label: String = "",
)

@Serializable
data class RbacGroupDto(
    val key: String = "",
    val label: String = "",
    val permissions: List<RbacPermissionItemDto> = emptyList(),
)

@Serializable
data class RbacRoleDto(
    val value: String = "",
    val label: String = "",
    val description: String = "",
    @SerialName("users_count") val usersCount: Int = 0,
    @SerialName("is_customized") val isCustomized: Boolean = false,
    val permissions: List<String> = emptyList(),
    @SerialName("default_permissions") val defaultPermissions: List<String> = emptyList(),
    @SerialName("locked_permissions") val lockedPermissions: List<String> = emptyList(),
)

@Serializable
data class RbacMatrixResponseDto(
    val message: String? = null,
    @SerialName("has_custom_rules") val hasCustomRules: Boolean = false,
    val groups: List<RbacGroupDto> = emptyList(),
    val roles: List<RbacRoleDto> = emptyList(),
)

// --- Admin Site Settings, Announcement, Diagnostics & Audit Logs ---

@Serializable
data class AnnouncementConfigDto(
    val enabled: Boolean = false,
    val text: String = "",
    @SerialName("cta_label") val ctaLabel: String = "",
    @SerialName("cta_url") val ctaUrl: String = "",
    val tone: String = "accent",
)

@Serializable
data class AdminSiteSettingsDto(
    @SerialName("brand_name") val brandName: String = "ShamimStack",
    @SerialName("brand_mark") val brandMark: String = "shamim",
    @SerialName("availability_status") val availabilityStatus: String = "open",
    @SerialName("availability_text") val availabilityText: String = "",
    @SerialName("work_preference") val workPreference: String = "",
    val timezone: String = "",
    @SerialName("response_sla") val responseSla: String = "",
    @SerialName("cv_mode") val cvMode: String = "resume",
    @SerialName("cv_external_url") val cvExternalUrl: String? = null,
    val currency: String = "USD",
    @SerialName("tax_rate_bps") val taxRateBps: Int = 0,
    @SerialName("business_name") val businessName: String = "",
    @SerialName("billing_email") val billingEmail: String = "",
    @SerialName("business_address") val businessAddress: String = "",
    @SerialName("tax_id") val taxId: String = "",
    @SerialName("invoice_footer") val invoiceFooter: String = "",
    val announcement: AnnouncementConfigDto = AnnouncementConfigDto(),
)

@Serializable
data class AdminSettingsResponseDto(
    val settings: AdminSiteSettingsDto = AdminSiteSettingsDto(),
)

@Serializable
data class RuntimeDiagnosticsDto(
    @SerialName("php_version") val phpVersion: String = "",
    @SerialName("laravel_version") val laravelVersion: String = "",
    val environment: String = "",
    @SerialName("app_debug") val appDebug: Boolean = false,
    val timezone: String = "",
    @SerialName("database_driver") val databaseDriver: String = "",
    @SerialName("cache_store") val cacheStore: String = "",
    @SerialName("queue_connection") val queueConnection: String = "",
    @SerialName("session_driver") val sessionDriver: String = "",
    @SerialName("storage_writable") val storageWritable: Boolean = true,
    @SerialName("cache_version") val cacheVersion: Int = 1,
)

@Serializable
data class SystemDiagnosticsResponseDto(
    val runtime: RuntimeDiagnosticsDto = RuntimeDiagnosticsDto(),
)

@Serializable
data class AuditActorDto(
    val id: Int = 0,
    val name: String = "",
    val email: String = "",
)

@Serializable
data class AuditLogItemDto(
    val id: Int = 0,
    val action: String = "",
    @SerialName("auditable_type") val auditableType: String? = null,
    @SerialName("auditable_id") val auditableId: String? = null,
    val actor: AuditActorDto? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class AuditLogsResponseDto(
    val data: List<AuditLogItemDto> = emptyList(),
)
