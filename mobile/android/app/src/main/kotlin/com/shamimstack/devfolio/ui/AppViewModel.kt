package com.shamimstack.devfolio.ui

import android.os.Build
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.shamimstack.devfolio.BuildConfig
import com.shamimstack.devfolio.core.model.*
import com.shamimstack.devfolio.core.network.ApiResult
import com.shamimstack.devfolio.core.network.DevFolioClient
import com.shamimstack.devfolio.core.security.AssistantCustomerInfo
import com.shamimstack.devfolio.core.security.TokenVault
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

enum class AppTab(val label: String) {
    Portfolio("Home"),
    Marketplace("Store"),
    AiBrain("AI Chat"),
    Blog("Writing"),
    Workspace("Account"),
}

data class DevFolioUiState(
    val activeTab: AppTab = AppTab.Portfolio,
    val darkTheme: Boolean = true,
    val themePreset: String = "autonomous-emerald",
    val apiBaseUrl: String = BuildConfig.API_BASE_URL,
    val canonicalSiteUrl: String = "https://www.shamimstack.com",
    val apiConnected: Boolean = false,
    val apiLatencyMs: Int? = null,
    val phpVersion: String = "",
    val laravelVersion: String = "",
    val lastSyncedAt: String? = null,
    val serverVersion: String = "4.3.0",
    val aiReady: Boolean = false,
    val telegramReady: Boolean = false,
    val enabledGatewaysCount: Int = 0,
    val user: AuthUserDto? = null,
    val toastMessage: String? = null,

    // Portfolio & Reviews
    val portfolioLoading: Boolean = true,
    val portfolioError: String? = null,
    val portfolio: PortfolioResponseDto? = null,
    val allReviews: List<CustomerReviewDto> = emptyList(),
    val reviewsSummary: CustomerReviewSummaryDto = CustomerReviewSummaryDto(),
    val activeReviewCategory: String = "all",

    // Marketplace & Checkout
    val productsLoading: Boolean = false,
    val productsError: String? = null,
    val products: List<ProductDto> = emptyList(),
    val activeProductDetail: ProductDetailResponseDto? = null,
    val activeOrderDetail: OrderDetailResponseDto? = null,
    val checkoutRedirectUrl: String? = null,
    val busyAction: Boolean = false,

    // Blog
    val postsLoading: Boolean = false,
    val postsError: String? = null,
    val posts: List<PostDto> = emptyList(),
    val activePostDetail: PostDto? = null,

    // AI Brain
    val aiLocale: String = "en",
    val aiLoading: Boolean = false,
    val aiError: String? = null,
    val aiSending: Boolean = false,
    val aiUploading: Boolean = false,
    val aiConversation: AiConversationDto? = null,
    val aiMessages: List<AiMessageDto> = emptyList(),
    val aiSuggestions: List<String> = emptyList(),
    val aiCsatSubmitted: Boolean = false,
    val aiCustomerInfo: AssistantCustomerInfo = AssistantCustomerInfo(),
    val aiEditingCustomerInfo: Boolean = false,

    // Workspace — Shared Client, Seller Studio & Admin Governance
    val workspaceSection: String = "",
    val authRegisterMode: Boolean = false,
    val authBusy: Boolean = false,
    val authError: String? = null,
    val personalMetrics: PersonalMetricsDto? = null,
    val buyerOrders: List<OrderDto> = emptyList(),
    val myPosts: List<DashboardPostDto> = emptyList(),
    val myDevices: List<MobileDeviceDto> = emptyList(),
    // Seller Studio
    val sellerMetrics: SellerMetricsDto? = null,
    val sellerProducts: List<SellerProductDto> = emptyList(),
    val sellerCategories: List<ProductCategoryDto> = emptyList(),
    val sellerPendingCount: Int = 0,
    // Admin Command Center
    val workspaceMetrics: PlatformMetricsDto? = null,
    val adminReviewQueueProducts: List<SellerProductDto> = emptyList(),
    val adminUsers: List<AdminUserDto> = emptyList(),
    val adminInquiries: List<AdminInquiryDto> = emptyList(),
    val adminOrders: List<OrderDto> = emptyList(),
    val adminReviews: List<AdminCustomerReviewDto> = emptyList(),
    val adminReviewCounts: AdminReviewCountsDto = AdminReviewCountsDto(),
    val adminInvites: List<AdminReviewInviteDto> = emptyList(),
    val adminConversations: List<AiConversationDto> = emptyList(),
    val adminGateways: List<AdminGatewayDto> = emptyList(),
    val adminLoading: Boolean = false,
    val activeAdminConversationPublicId: String? = null,
    val adminSupportFilter: String = "all",
    val adminReplying: Boolean = false,

    // Real-Time Push & In-App Notification Center
    val notifications: List<UserNotificationDto> = emptyList(),
    val unreadNotificationsCount: Int = 0,
    val activePopupNotification: UserNotificationDto? = null,
)

class AppViewModel(
    private val vault: TokenVault,
    private val client: DevFolioClient,
) : ViewModel() {

    private val _state = MutableStateFlow(
        DevFolioUiState(
            darkTheme = vault.getDarkThemePreference() ?: true,
            themePreset = vault.getThemePresetPreference() ?: "autonomous-emerald",
            apiBaseUrl = vault.getApiBaseUrl(),
            aiCustomerInfo = vault.getAssistantCustomerInfo(),
        ),
    )
    val state: StateFlow<DevFolioUiState> = _state.asStateFlow()

    var onPushNotification: ((UserNotificationDto) -> Unit)? = null
    private var notificationsBootstrapped: Boolean = false

    init {
        refreshAll()
        startAiPollingLoop()
        startLiveNotificationsAndSupportLoop()
    }

    fun selectTab(tab: AppTab) {
        val prevTab = _state.value.activeTab
        _state.update { it.copy(activeTab = tab) }
        if (prevTab == AppTab.AiBrain && tab != AppTab.AiBrain) {
            notifyAssistantPresence("left")
        }
        when (tab) {
            AppTab.Marketplace -> if (_state.value.products.isEmpty()) loadProducts()
            AppTab.Blog -> if (_state.value.posts.isEmpty()) loadPosts()
            AppTab.AiBrain -> {
                val conv = _state.value.aiConversation
                val signedIn = _state.value.user != null
                if (conv == null || (signedIn && !conv.isAuthenticatedMember)) {
                    restoreAssistantSessionIfAny()
                } else {
                    notifyAssistantPresence("online")
                }
            }
            AppTab.Workspace -> if (_state.value.user != null) loadWorkspaceData()
            AppTab.Portfolio -> if (_state.value.portfolio == null) loadPortfolio()
        }
    }

    fun toggleTheme() {
        val next = !_state.value.darkTheme
        vault.setDarkThemePreference(next)
        _state.update { it.copy(darkTheme = next) }
    }

    fun setDarkTheme(isDark: Boolean) {
        vault.setDarkThemePreference(isDark)
        _state.update { it.copy(darkTheme = isDark) }
    }

    fun selectThemePreset(presetId: String) {
        vault.setThemePresetPreference(presetId)
        _state.update { it.copy(themePreset = presetId) }
    }

    fun openWorkspaceSection(sectionKey: String) {
        _state.update {
            it.copy(
                activeTab = AppTab.Workspace,
                workspaceSection = sectionKey,
            )
        }
        if (_state.value.user != null) {
            loadWorkspaceData()
        }
    }

    fun openAuthScreen(registerMode: Boolean) {
        _state.update {
            it.copy(
                activeTab = AppTab.Workspace,
                authRegisterMode = registerMode,
                authError = null,
            )
        }
    }

    fun setAuthRegisterMode(registerMode: Boolean) {
        _state.update { it.copy(authRegisterMode = registerMode, authError = null) }
    }

    fun defaultSectionFor(user: AuthUserDto?): String = when {
        user == null -> ""
        user.isAdmin -> "overview_mgmt"
        user.isSeller -> "overview_creator"
        else -> "overview_personal"
    }

    fun resolvedWorkspaceSection(): String {
        val user = _state.value.user ?: return ""
        val current = _state.value.workspaceSection
        val allowed = when {
            user.isAdmin -> setOf(
                "overview_mgmt", "pkg_queue", "members", "reviews",
                "inquiries", "inbox", "gateways", "all_orders", "profile",
            )
            user.isSeller -> setOf("overview_creator", "my_packages", "my_posts", "orders", "profile")
            else -> setOf("overview_personal", "orders", "my_posts", "profile")
        }
        return if (current in allowed) current else defaultSectionFor(user)
    }

    fun updateApiBaseUrl(url: String) {
        if (!vault.setApiBaseUrl(url)) {
            showToast("Invalid server URL. Use https:// (or local 127.0.0.1 / 10.0.2.2 / LAN IP in debug).")
            return
        }
        _state.update { it.copy(apiBaseUrl = vault.getApiBaseUrl()) }
        showToast("Connected endpoint: ${vault.getApiBaseUrl()}")
        refreshAll()
    }

    fun clearAuthError() {
        _state.update { it.copy(authError = null) }
    }

    fun clearToast() {
        _state.update { it.copy(toastMessage = null) }
    }

    fun showToast(message: String) {
        _state.update { it.copy(toastMessage = message) }
    }

    fun clearCheckoutRedirect() {
        _state.update { it.copy(checkoutRedirectUrl = null) }
    }

    private fun isLikelyEmulator(): Boolean {
        val fp = Build.FINGERPRINT.orEmpty().lowercase()
        val model = Build.MODEL.orEmpty().lowercase()
        val product = Build.PRODUCT.orEmpty().lowercase()
        return fp.contains("generic") || fp.contains("emulator") || model.contains("sdk") || model.contains("emulator") || product.contains("sdk")
    }

    private suspend fun tryAutoDiscoverDebugEndpoint(): Boolean {
        if (!BuildConfig.DEBUG) return false
        val current = vault.getApiBaseUrl()
        val lan = BuildConfig.LAN_API_BASE_URL.trim().trimEnd('/')
        val ordered = if (isLikelyEmulator()) {
            listOf("http://10.0.2.2:8000/api/v1", "http://127.0.0.1:8000/api/v1", lan)
        } else {
            listOf(lan, "http://127.0.0.1:8000/api/v1", "http://10.0.2.2:8000/api/v1")
        }.filter { it.isNotBlank() && it != current }.distinct()

        for (candidate in ordered) {
            if (client.probeEndpoint(candidate) && vault.setApiBaseUrl(candidate)) {
                _state.update { it.copy(apiBaseUrl = vault.getApiBaseUrl()) }
                return true
            }
        }
        return false
    }

    fun pingHealth(showToastOnResult: Boolean = false) {
        viewModelScope.launch {
            val started = System.currentTimeMillis()
            when (val res = client.getHealth()) {
                is ApiResult.Success -> {
                    val elapsed = (System.currentTimeMillis() - started).toInt().coerceAtLeast(1)
                    _state.update {
                        it.copy(
                            apiBaseUrl = vault.getApiBaseUrl(),
                            apiConnected = res.data.status.equals("ok", ignoreCase = true),
                            apiLatencyMs = elapsed,
                            phpVersion = res.data.phpVersion,
                            laravelVersion = res.data.laravelVersion,
                            lastSyncedAt = res.data.timestamp,
                        )
                    }
                    if (showToastOnResult) {
                        showToast("Live API online (${elapsed}ms) · ${vault.getApiBaseUrl()}")
                    }
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(apiConnected = false, apiLatencyMs = null) }
                    if (showToastOnResult) {
                        showToast("Server check failed: ${res.message}")
                    }
                }
            }
        }
    }

    fun refreshAll() {
        viewModelScope.launch {
            val cfgStart = System.currentTimeMillis()
            var cfg = client.getMobileConfig()
            if (cfg is ApiResult.Failure && cfg.statusCode == 0) {
                if (tryAutoDiscoverDebugEndpoint()) {
                    cfg = client.getMobileConfig()
                }
            }
            val cfgElapsed = (System.currentTimeMillis() - cfgStart).toInt().coerceAtLeast(1)
            when (val resolved = cfg) {
                is ApiResult.Success -> _state.update {
                    it.copy(
                        apiBaseUrl = vault.getApiBaseUrl(),
                        canonicalSiteUrl = resolved.data.app.siteUrl.ifBlank { "https://www.shamimstack.com" },
                        apiConnected = true,
                        apiLatencyMs = cfgElapsed,
                        themePreset = vault.getThemePresetPreference() ?: resolved.data.theme.preset,
                        serverVersion = resolved.data.app.serverVersion,
                        aiReady = resolved.data.features.aiReady,
                        telegramReady = resolved.data.features.telegramReady,
                        enabledGatewaysCount = resolved.data.features.enabledGatewaysCount,
                    )
                }
                is ApiResult.Failure -> _state.update { it.copy(apiConnected = false) }
            }

            pingHealth(showToastOnResult = false)

            when (val boot = client.getBootstrap()) {
                is ApiResult.Success -> {
                    _state.update {
                        it.copy(
                            user = boot.data.user,
                            enabledGatewaysCount = boot.data.enabledGatewaysCount,
                        )
                    }
                    if (boot.data.user != null) {
                        loadWorkspaceData()
                    }
                }
                is ApiResult.Failure -> Unit
            }

            loadPortfolio()
            loadProducts()
            loadPosts()
        }
    }

    // --- Portfolio & Verified Client Reviews ---

    fun loadPortfolio() {
        viewModelScope.launch {
            _state.update { it.copy(portfolioLoading = true, portfolioError = null) }
            when (val res = client.getPortfolio()) {
                is ApiResult.Success -> _state.update {
                    it.copy(
                        portfolioLoading = false,
                        portfolio = res.data,
                        reviewsSummary = res.data.reviewsSummary,
                        allReviews = res.data.featuredReviews,
                    )
                }
                is ApiResult.Failure -> _state.update {
                    it.copy(portfolioLoading = false, portfolioError = res.message)
                }
            }
        }
    }

    fun setReviewCategory(category: String) {
        _state.update { it.copy(activeReviewCategory = category) }
    }

    fun toggleHelpful(publicId: String) {
        viewModelScope.launch {
            when (val res = client.toggleReviewHelpful(publicId)) {
                is ApiResult.Success -> {
                    val updated = res.data
                    _state.update { st ->
                        val nextReviews = st.allReviews.map { r ->
                            if (r.publicId == updated.publicId) {
                                r.copy(helpfulCount = updated.helpfulCount, viewerVoted = updated.viewerVoted)
                            } else r
                        }
                        st.copy(allReviews = nextReviews)
                    }
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun submitReview(
        reviewerName: String,
        reviewerEmail: String,
        reviewerRole: String,
        reviewerCompany: String,
        serviceCategory: String,
        projectTitle: String,
        rating: Int,
        headline: String,
        body: String,
        wouldRecommend: Boolean,
        orderNumber: String? = null,
        productId: Int? = null,
        onSuccess: () -> Unit,
    ) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (
                val res = client.submitReview(
                    reviewerName = reviewerName,
                    reviewerEmail = reviewerEmail,
                    reviewerRole = reviewerRole,
                    reviewerCompany = reviewerCompany,
                    serviceCategory = serviceCategory,
                    projectTitle = projectTitle,
                    rating = rating,
                    qualityRating = rating,
                    communicationRating = rating,
                    timelinessRating = rating,
                    wouldRecommend = wouldRecommend,
                    headline = headline,
                    body = body,
                    orderNumber = orderNumber,
                    productId = productId,
                )
            ) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message)
                    if (res.data.published) loadPortfolio()
                    if (_state.value.user?.isAdmin == true) loadAdminData()
                    onSuccess()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun submitHireInquiry(
        name: String,
        email: String,
        company: String,
        type: String,
        subject: String,
        message: String,
        hiringRole: String? = null,
        engagementModel: String? = null,
        onSuccess: () -> Unit,
    ) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (
                val res = client.submitInquiry(
                    name = name,
                    email = email,
                    company = company,
                    type = type,
                    subject = subject,
                    message = message,
                    hiringRole = hiringRole,
                    engagementModel = engagementModel,
                )
            ) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message.ifBlank { "Inquiry logged! Shamim will respond shortly." })
                    onSuccess()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    // --- Marketplace & 7-Gateway Checkout ---

    fun loadProducts(query: String = "", pricing: String = "") {
        viewModelScope.launch {
            _state.update { it.copy(productsLoading = true, productsError = null) }
            when (val res = client.getProducts(query = query, pricing = pricing)) {
                is ApiResult.Success -> _state.update { it.copy(productsLoading = false, products = res.data.data) }
                is ApiResult.Failure -> _state.update { it.copy(productsLoading = false, productsError = res.message) }
            }
        }
    }

    fun openProductDetail(slug: String) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.getProductDetail(slug)) {
                is ApiResult.Success -> _state.update { it.copy(busyAction = false, activeProductDetail = res.data) }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun closeProductDetail() {
        _state.update { it.copy(activeProductDetail = null) }
    }

    fun createQuickOrder(product: ProductDto, flow: String) {
        if (_state.value.user == null) {
            showToast("Please sign in under Account to purchase or claim licenses.")
            _state.update { it.copy(activeProductDetail = null, activeTab = AppTab.Workspace) }
            return
        }
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.createOrder(flow = flow, productId = product.id)) {
                is ApiResult.Success -> {
                    showToast(res.data.message)
                    loadOrders()
                    openOrderCheckout(res.data.order.orderNumber)
                    _state.update { it.copy(busyAction = false, activeProductDetail = null) }
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun openOrderCheckout(orderNumber: String) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.getOrderDetail(orderNumber)) {
                is ApiResult.Success -> _state.update { it.copy(busyAction = false, activeOrderDetail = res.data) }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun closeOrderCheckout() {
        _state.update { it.copy(activeOrderDetail = null) }
    }

    fun payOrder(
        orderNumber: String,
        driver: String,
        billingPhone: String? = null,
        manualRef: String? = null,
        manualSender: String? = null,
        cryptoCurrency: String? = null,
    ) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (
                val res = client.initiatePayment(
                    orderNumber = orderNumber,
                    gatewayDriver = driver,
                    billingPhone = billingPhone,
                    manualReference = manualRef,
                    manualSender = manualSender,
                    cryptoCurrency = cryptoCurrency,
                )
            ) {
                is ApiResult.Success -> {
                    _state.update {
                        it.copy(
                            busyAction = false,
                            checkoutRedirectUrl = res.data.redirectUrl,
                            activeOrderDetail = it.activeOrderDetail?.copy(order = res.data.order),
                        )
                    }
                    showToast(res.data.message ?: "Payment initiated.")
                    loadOrders()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    // --- Technical Blog ---

    fun loadPosts(query: String = "") {
        viewModelScope.launch {
            _state.update { it.copy(postsLoading = true, postsError = null) }
            when (val res = client.getPosts(query)) {
                is ApiResult.Success -> _state.update { it.copy(postsLoading = false, posts = res.data.data, postsError = null) }
                is ApiResult.Failure -> _state.update { it.copy(postsLoading = false, postsError = res.message) }
            }
        }
    }

    fun openPostDetail(slug: String) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.getPostDetail(slug)) {
                is ApiResult.Success -> _state.update { it.copy(busyAction = false, activePostDetail = res.data.post) }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun closePostDetail() {
        _state.update { it.copy(activePostDetail = null) }
    }

    // --- Self-Learning AI Brain, Document Upload & Telegram Handoff ---

    fun notifyAssistantPresence(presenceState: String) {
        val publicId = vault.getAssistantPublicId() ?: return
        val token = vault.getAssistantToken() ?: return
        if (_state.value.aiConversation == null) return
        viewModelScope.launch {
            when (val res = client.updateAssistantPresence(publicId, token, presenceState)) {
                is ApiResult.Success -> _state.update { st ->
                    st.copy(
                        aiConversation = st.aiConversation?.copy(
                            visitorIsOnline = res.data.visitorIsOnline,
                            visitorLastSeenAt = res.data.visitorLastSeenAt,
                        ),
                    )
                }
                is ApiResult.Failure -> Unit
            }
        }
    }

    fun autoStartAuthenticatedMemberChat(locale: String = _state.value.aiLocale) {
        val signedInUser = _state.value.user ?: return
        viewModelScope.launch {
            _state.update { it.copy(aiLoading = true, aiError = null, aiLocale = locale, aiEditingCustomerInfo = false) }
            when (
                val created = client.createAssistantConversation(
                    locale = locale,
                    mode = "general",
                    visitorName = signedInUser.name,
                    visitorEmail = signedInUser.email,
                    projectType = "general",
                    requireCustomerInfo = false,
                )
            ) {
                is ApiResult.Success -> {
                    val conv = created.data.conversation
                    vault.setAssistantSession(conv.publicId, created.data.sessionToken)
                    _state.update {
                        it.copy(
                            aiLoading = false,
                            aiError = null,
                            aiConversation = conv,
                            aiMessages = created.data.messages,
                            aiSuggestions = emptyList(),
                            aiCsatSubmitted = false,
                            aiEditingCustomerInfo = false,
                        )
                    }
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(aiLoading = false, aiError = created.message) }
                    showToast(created.message)
                }
            }
        }
    }

    fun restoreAssistantSessionIfAny() {
        val signedInUser = _state.value.user
        val savedId = vault.getAssistantPublicId()
        val savedTok = vault.getAssistantToken()
        if (savedId == null || savedTok == null) {
            if (signedInUser != null) {
                autoStartAuthenticatedMemberChat()
            } else {
                _state.update { it.copy(aiLoading = false, aiError = null) }
            }
            return
        }
        viewModelScope.launch {
            _state.update { it.copy(aiLoading = true, aiError = null) }
            when (val existing = client.getAssistantConversation(savedId, savedTok)) {
                is ApiResult.Success -> {
                    val conv = existing.data.conversation
                    // If the user is now signed in but the cached session belonged to a guest or another account,
                    // start a fresh verified member session so they never hit the guest form.
                    if (signedInUser != null && (!conv.isAuthenticatedMember || (conv.userId != null && conv.userId != signedInUser.id))) {
                        vault.setAssistantSession(null, null)
                        autoStartAuthenticatedMemberChat()
                        return@launch
                    }
                    val mergedInfo = AssistantCustomerInfo(
                        name = conv.visitorName?.takeIf { it.isNotBlank() } ?: _state.value.aiCustomerInfo.name,
                        email = conv.visitorEmail?.takeIf { it.isNotBlank() } ?: _state.value.aiCustomerInfo.email,
                        phone = conv.clientPhone?.takeIf { it.isNotBlank() } ?: _state.value.aiCustomerInfo.phone,
                        company = conv.visitorCompany?.takeIf { it.isNotBlank() } ?: _state.value.aiCustomerInfo.company,
                        topic = conv.projectType?.takeIf { it.isNotBlank() } ?: _state.value.aiCustomerInfo.topic,
                    )
                    _state.update {
                        it.copy(
                            aiLoading = false,
                            aiError = null,
                            aiLocale = conv.locale.ifBlank { it.aiLocale },
                            aiConversation = conv,
                            aiMessages = existing.data.messages,
                            aiCustomerInfo = mergedInfo,
                        )
                    }
                    notifyAssistantPresence("online")
                }
                is ApiResult.Failure -> {
                    vault.setAssistantSession(null, null)
                    _state.update { it.copy(aiLoading = false, aiConversation = null, aiMessages = emptyList()) }
                    if (signedInUser != null) {
                        autoStartAuthenticatedMemberChat()
                    }
                }
            }
        }
    }

    fun setAiLocale(locale: String) {
        _state.update { it.copy(aiLocale = locale) }
        val conv = _state.value.aiConversation ?: return
        val savedId = vault.getAssistantPublicId() ?: return
        val savedTok = vault.getAssistantToken() ?: return
        if (_state.value.user != null && _state.value.aiMessages.size <= 1) {
            autoStartAuthenticatedMemberChat(locale = locale)
            return
        }
        if (!conv.customerInfoCompleted && !conv.isAuthenticatedMember) return
        val info = _state.value.aiCustomerInfo
        if (_state.value.aiMessages.size <= 1) {
            startOrUpdateAssistantWithCustomerInfo(
                name = conv.visitorName ?: info.name,
                email = conv.visitorEmail ?: info.email,
                phone = conv.clientPhone ?: info.phone,
                company = conv.visitorCompany ?: info.company,
                topic = conv.projectType ?: info.topic,
                locale = locale,
                forceNewThread = true,
            )
        } else {
            viewModelScope.launch {
                client.updateAssistantCustomerInfo(
                    publicId = savedId,
                    token = savedTok,
                    visitorName = conv.visitorName ?: info.name,
                    visitorEmail = conv.visitorEmail ?: info.email,
                    visitorCompany = conv.visitorCompany ?: info.company,
                    clientPhone = conv.clientPhone ?: info.phone,
                    projectType = conv.projectType ?: info.topic,
                    locale = locale,
                )
            }
        }
    }

    fun setAiEditingCustomerInfo(editing: Boolean) {
        _state.update { it.copy(aiEditingCustomerInfo = editing, aiError = null) }
    }

    fun resetAssistantThread() {
        notifyAssistantPresence("left")
        vault.setAssistantSession(null, null)
        _state.update {
            it.copy(
                aiLoading = false,
                aiError = null,
                aiConversation = null,
                aiMessages = emptyList(),
                aiSuggestions = emptyList(),
                aiCsatSubmitted = false,
                aiEditingCustomerInfo = false,
            )
        }
        if (_state.value.user != null) {
            autoStartAuthenticatedMemberChat()
        }
    }

    fun startOrUpdateAssistantWithCustomerInfo(
        name: String,
        email: String,
        phone: String,
        company: String,
        topic: String,
        locale: String = _state.value.aiLocale,
        forceNewThread: Boolean = false,
    ) {
        val cleanName = name.trim()
        val cleanEmail = email.trim()
        val cleanPhone = phone.trim()
        val cleanCompany = company.trim()
        val cleanTopic = topic.trim().ifBlank { "consulting" }

        if (cleanName.length < 2 || !cleanEmail.contains("@")) {
            val msg = if (locale == "bn") {
                "চ্যাট শুরু করতে অনুগ্রহ করে আপনার নাম ও সঠিক ইমেইল দিন।"
            } else {
                "Please enter your full name and a valid email address."
            }
            _state.update { it.copy(aiError = msg) }
            showToast(msg)
            return
        }

        val savedInfo = AssistantCustomerInfo(
            name = cleanName,
            email = cleanEmail,
            phone = cleanPhone,
            company = cleanCompany,
            topic = cleanTopic,
        )
        vault.setAssistantCustomerInfo(savedInfo)

        viewModelScope.launch {
            _state.update {
                it.copy(
                    aiLoading = true,
                    aiError = null,
                    aiLocale = locale,
                    aiCustomerInfo = savedInfo,
                )
            }

            val existingConv = _state.value.aiConversation
            val existingId = vault.getAssistantPublicId()
            val existingTok = vault.getAssistantToken()

            if (!forceNewThread && existingConv != null && existingId != null && existingTok != null) {
                when (
                    val updated = client.updateAssistantCustomerInfo(
                        publicId = existingId,
                        token = existingTok,
                        visitorName = cleanName,
                        visitorEmail = cleanEmail,
                        visitorCompany = cleanCompany,
                        clientPhone = cleanPhone,
                        projectType = cleanTopic,
                        locale = locale,
                    )
                ) {
                    is ApiResult.Success -> {
                        _state.update {
                            it.copy(
                                aiLoading = false,
                                aiError = null,
                                aiConversation = updated.data.conversation,
                                aiEditingCustomerInfo = false,
                            )
                        }
                        showToast(if (locale == "bn") "আপনার তথ্য আপডেট হয়েছে!" else "Your details have been updated.")
                    }
                    is ApiResult.Failure -> {
                        _state.update { it.copy(aiLoading = false, aiError = updated.message) }
                        showToast(updated.message)
                    }
                }
                return@launch
            }

            val mappedMode = when (cleanTopic) {
                "consulting" -> "discovery"
                "support" -> "support"
                "hiring" -> "hiring"
                else -> "general"
            }

            when (
                val created = client.createAssistantConversation(
                    locale = locale,
                    mode = mappedMode,
                    visitorName = cleanName,
                    visitorEmail = cleanEmail,
                    visitorCompany = cleanCompany.ifBlank { null },
                    clientPhone = cleanPhone.ifBlank { null },
                    projectType = cleanTopic,
                    requireCustomerInfo = true,
                )
            ) {
                is ApiResult.Success -> {
                    vault.setAssistantSession(created.data.conversation.publicId, created.data.sessionToken)
                    _state.update {
                        it.copy(
                            aiLoading = false,
                            aiError = null,
                            aiConversation = created.data.conversation,
                            aiMessages = created.data.messages,
                            aiSuggestions = emptyList(),
                            aiCsatSubmitted = false,
                            aiEditingCustomerInfo = false,
                        )
                    }
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(aiLoading = false, aiError = created.message) }
                    showToast(created.message)
                }
            }
        }
    }

    fun bootAssistant(forceNew: Boolean = false, locale: String = _state.value.aiLocale) {
        if (forceNew) {
            _state.update { it.copy(aiLocale = locale) }
            resetAssistantThread()
        } else {
            restoreAssistantSessionIfAny()
        }
    }

    fun sendAssistantMessage(text: String) {
        val clean = text.trim()
        if (clean.isEmpty() || _state.value.aiSending) return
        val publicId = vault.getAssistantPublicId()
        val token = vault.getAssistantToken()
        val conv = _state.value.aiConversation
        if (publicId == null || token == null || conv == null || (!conv.customerInfoCompleted && !conv.isAuthenticatedMember)) {
            showToast(
                if (_state.value.aiLocale == "bn") {
                    "প্রথমে আপনার নাম ও ইমেইল দিয়ে চ্যাট শুরু করুন।"
                } else {
                    "Please enter your name & email first to start chatting."
                },
            )
            return
        }
        viewModelScope.launch {
            _state.update { it.copy(aiSending = true) }

            when (val res = client.sendAssistantMessage(publicId, token, clean)) {
                is ApiResult.Success -> {
                    _state.update { st ->
                        val next = st.aiMessages.toMutableList()
                        val seen = next.map { it.id }.toMutableSet()
                        res.data.visitorMessage?.let { if (seen.add(it.id)) next.add(it) }
                        res.data.replyMessage?.let { if (seen.add(it.id)) next.add(it) }
                        st.copy(
                            aiSending = false,
                            aiConversation = res.data.conversation,
                            aiMessages = next,
                            aiSuggestions = res.data.suggestedActions,
                        )
                    }
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(aiSending = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun uploadAssistantDoc(fileName: String, mimeType: String, bytes: ByteArray) {
        val publicId = vault.getAssistantPublicId()
        val token = vault.getAssistantToken()
        if (publicId == null || token == null) {
            showToast("Start a chat session first to attach project documents.")
            return
        }
        viewModelScope.launch {
            _state.update { it.copy(aiUploading = true) }
            when (val res = client.uploadAssistantDocument(publicId, token, fileName, mimeType, bytes)) {
                is ApiResult.Success -> {
                    _state.update { st ->
                        val next = st.aiMessages.toMutableList()
                        val seen = next.map { it.id }.toMutableSet()
                        res.data.visitorMessage?.let { if (seen.add(it.id)) next.add(it) }
                        res.data.replyMessage?.let { if (seen.add(it.id)) next.add(it) }
                        st.copy(
                            aiUploading = false,
                            aiConversation = res.data.conversation,
                            aiMessages = next,
                            aiSuggestions = res.data.suggestedActions,
                        )
                    }
                    showToast(res.data.message ?: "Document scanned & analyzed by AI Brain!")
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(aiUploading = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun sendAssistantFeedback(messageId: Int, feedback: String) {
        val publicId = vault.getAssistantPublicId() ?: return
        val token = vault.getAssistantToken() ?: return
        viewModelScope.launch {
            when (val res = client.submitAssistantFeedback(publicId, token, messageId, feedback)) {
                is ApiResult.Success -> {
                    _state.update { st ->
                        st.copy(
                            aiMessages = st.aiMessages.map { m ->
                                if (m.id == messageId) m.copy(feedback = feedback) else m
                            },
                        )
                    }
                    showToast(if (feedback == "helpful") "Reinforced into AI Brain memory." else "Marked for AI Brain tuning.")
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun escalateToTelegram(name: String, email: String, company: String, reason: String, onDone: () -> Unit) {
        val publicId = vault.getAssistantPublicId() ?: return
        val token = vault.getAssistantToken() ?: return
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.approveTelegramHandoff(publicId, token, name, email, company, reason)) {
                is ApiResult.Success -> {
                    _state.update { st ->
                        val next = st.aiMessages.toMutableList()
                        res.data.systemMessage?.let { msg -> if (next.none { it.id == msg.id }) next.add(msg) }
                        st.copy(busyAction = false, aiConversation = res.data.conversation, aiMessages = next)
                    }
                    showToast(
                        if (res.data.telegramDelivered) "Connected live to Shamim on Telegram!" else "Escalated with priority to Shamim.",
                    )
                    onDone()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun submitChatCsat(rating: Int, name: String, comment: String) {
        val publicId = vault.getAssistantPublicId() ?: return
        val token = vault.getAssistantToken() ?: return
        viewModelScope.launch {
            val conv = _state.value.aiConversation
            val cleanComment = comment.trim().ifBlank { "Rated $rating/5 via native Android AI Brain support." }
            val bodyText = if (cleanComment.length >= 15) cleanComment else "$cleanComment (Android App CSAT)"
            when (
                val res = client.submitReview(
                    reviewerName = name.trim().ifBlank { conv?.visitorName ?: _state.value.user?.name ?: "Android Client" },
                    reviewerEmail = conv?.visitorEmail ?: _state.value.user?.email,
                    reviewerRole = null,
                    reviewerCompany = conv?.visitorCompany,
                    serviceCategory = "support",
                    projectTitle = "AI Brain & Telegram Support (Android)",
                    rating = rating,
                    qualityRating = rating,
                    communicationRating = rating,
                    timelinessRating = rating,
                    wouldRecommend = rating >= 4,
                    headline = "$rating/5 satisfaction via ShamimStack Android App",
                    body = bodyText,
                    conversationPublicId = publicId,
                    assistantToken = token,
                )
            ) {
                is ApiResult.Success -> {
                    _state.update { it.copy(aiCsatSubmitted = true) }
                    showToast(res.data.message)
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    private fun startAiPollingLoop() {
        viewModelScope.launch {
            while (true) {
                delay(5000L)
                val st = _state.value
                val publicId = vault.getAssistantPublicId()
                val token = vault.getAssistantToken()
                if (st.activeTab == AppTab.AiBrain && publicId != null && token != null && !st.aiSending) {
                    when (val polled = client.getAssistantConversation(publicId, token)) {
                        is ApiResult.Success -> {
                            if (polled.data.messages.size != st.aiMessages.size || polled.data.conversation.status != st.aiConversation?.status) {
                                _state.update {
                                    it.copy(
                                        aiConversation = polled.data.conversation,
                                        aiMessages = polled.data.messages,
                                    )
                                }
                            }
                        }
                        is ApiResult.Failure -> Unit
                    }
                }
            }
        }
    }

    // --- Authentication, Buyer Orders & Admin Command Center ---

    fun signIn(email: String, password: String) {
        viewModelScope.launch {
            _state.update { it.copy(authBusy = true, authError = null) }
            val deviceName = "Android ${Build.MANUFACTURER} ${Build.MODEL}".trim()
            when (val res = client.login(email.trim(), password, deviceName)) {
                is ApiResult.Success -> {
                    res.data.token?.let { vault.setAuthToken(it) }
                    val signedInUser = res.data.user
                    if (_state.value.aiConversation?.isAuthenticatedMember != true) {
                        vault.setAssistantSession(null, null)
                    }
                    _state.update {
                        it.copy(
                            authBusy = false,
                            user = signedInUser,
                            authError = null,
                            workspaceSection = defaultSectionFor(signedInUser),
                            aiConversation = if (it.aiConversation?.isAuthenticatedMember == true) it.aiConversation else null,
                            aiMessages = if (it.aiConversation?.isAuthenticatedMember == true) it.aiMessages else emptyList(),
                            aiEditingCustomerInfo = false,
                        )
                    }
                    showToast("Signed in as ${signedInUser?.name ?: email}")
                    client.registerMobileDevice(deviceName, BuildConfig.VERSION_NAME)
                    notificationsBootstrapped = false
                    loadNotifications(initial = true)
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> _state.update { it.copy(authBusy = false, authError = res.message) }
            }
        }
    }

    fun registerAccount(name: String, email: String, password: String, accountType: String = "user") {
        viewModelScope.launch {
            _state.update { it.copy(authBusy = true, authError = null) }
            val deviceName = "Android ${Build.MANUFACTURER} ${Build.MODEL}".trim()
            when (val res = client.register(name.trim(), email.trim(), password, accountType, deviceName)) {
                is ApiResult.Success -> {
                    res.data.token?.let { vault.setAuthToken(it) }
                    val createdUser = res.data.user
                    vault.setAssistantSession(null, null)
                    _state.update {
                        it.copy(
                            authBusy = false,
                            user = createdUser,
                            authError = null,
                            authRegisterMode = false,
                            workspaceSection = defaultSectionFor(createdUser),
                            aiConversation = null,
                            aiMessages = emptyList(),
                            aiEditingCustomerInfo = false,
                        )
                    }
                    showToast("Welcome, ${createdUser?.name ?: name}!")
                    client.registerMobileDevice(deviceName, BuildConfig.VERSION_NAME)
                    notificationsBootstrapped = false
                    loadNotifications(initial = true)
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> _state.update { it.copy(authBusy = false, authError = res.message) }
            }
        }
    }

    fun signOut() {
        viewModelScope.launch {
            val savedId = vault.getAssistantPublicId()
            val savedTok = vault.getAssistantToken()
            if (savedId != null && savedTok != null && _state.value.aiConversation?.isAuthenticatedMember == true) {
                client.updateAssistantPresence(savedId, savedTok, "left")
            }
            client.logout()
            vault.clearAuth()
            vault.setAssistantSession(null, null)
            notificationsBootstrapped = false
            _state.update {
                it.copy(
                    user = null,
                    workspaceSection = "",
                    authRegisterMode = false,
                    authError = null,
                    aiConversation = null,
                    aiMessages = emptyList(),
                    aiSuggestions = emptyList(),
                    aiEditingCustomerInfo = false,
                    activeAdminConversationPublicId = null,
                    notifications = emptyList(),
                    unreadNotificationsCount = 0,
                    activePopupNotification = null,
                    activeProductDetail = null,
                    activeOrderDetail = null,
                    checkoutRedirectUrl = null,
                    personalMetrics = null,
                    buyerOrders = emptyList(),
                    myPosts = emptyList(),
                    myDevices = emptyList(),
                    sellerMetrics = null,
                    sellerProducts = emptyList(),
                    sellerCategories = emptyList(),
                    sellerPendingCount = 0,
                    workspaceMetrics = null,
                    adminReviewQueueProducts = emptyList(),
                    adminUsers = emptyList(),
                    adminInquiries = emptyList(),
                    adminOrders = emptyList(),
                    adminReviews = emptyList(),
                    adminInvites = emptyList(),
                    adminConversations = emptyList(),
                    adminGateways = emptyList(),
                )
            }
            showToast("Signed out.")
        }
    }

    fun loadWorkspaceData() {
        val currentUser = _state.value.user ?: return
        loadOrders()
        viewModelScope.launch {
            _state.update { it.copy(adminLoading = true) }
            coroutineScope {
                launch {
                    when (val ov = client.getWorkspaceOverview()) {
                        is ApiResult.Success -> _state.update {
                            it.copy(
                                personalMetrics = ov.data.personal?.metrics,
                                sellerMetrics = ov.data.commerce?.metrics,
                                workspaceMetrics = ov.data.platform?.metrics,
                            )
                        }
                        is ApiResult.Failure -> {
                            if (ov.statusCode == 401 || ov.statusCode == 403) {
                                vault.clearAuth()
                                _state.update { it.copy(user = null, authError = ov.message) }
                            }
                        }
                    }
                }
                launch {
                    when (val postsRes = client.getDashboardPosts()) {
                        is ApiResult.Success -> _state.update { it.copy(myPosts = postsRes.data.data) }
                        is ApiResult.Failure -> Unit
                    }
                }
                launch {
                    when (val devRes = client.getMobileDevices()) {
                        is ApiResult.Success -> _state.update { it.copy(myDevices = devRes.data.devices) }
                        is ApiResult.Failure -> Unit
                    }
                }
                if (currentUser.isSeller || currentUser.isAdmin) {
                    launch { loadSellerDataInternal(isAdmin = currentUser.isAdmin) }
                }
                if (currentUser.isAdmin) {
                    launch { loadAdminDataInternal() }
                }
            }
            _state.update { it.copy(adminLoading = false) }
        }
    }

    private suspend fun loadSellerDataInternal(isAdmin: Boolean) = coroutineScope {
        launch {
            when (val sOv = client.getSellerOverview()) {
                is ApiResult.Success -> _state.update { it.copy(sellerMetrics = sOv.data.metrics) }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val sProd = client.getSellerProducts(scope = if (isAdmin) "all" else "mine")) {
                is ApiResult.Success -> _state.update {
                    it.copy(
                        sellerProducts = sProd.data.data,
                        sellerCategories = sProd.data.categories,
                        sellerPendingCount = sProd.data.pendingReviewCount,
                    )
                }
                is ApiResult.Failure -> Unit
            }
        }
        if (isAdmin) {
            launch {
                when (val queue = client.getSellerProducts(scope = "review")) {
                    is ApiResult.Success -> _state.update { it.copy(adminReviewQueueProducts = queue.data.data) }
                    is ApiResult.Failure -> Unit
                }
            }
        }
    }

    private suspend fun loadAdminDataInternal() = coroutineScope {
        launch {
            when (val usr = client.getAdminUsers()) {
                is ApiResult.Success -> _state.update { it.copy(adminUsers = usr.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val inq = client.getAdminInquiries()) {
                is ApiResult.Success -> _state.update { it.copy(adminInquiries = inq.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val ord = client.getAdminOrders()) {
                is ApiResult.Success -> _state.update { it.copy(adminOrders = ord.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val rev = client.getAdminReviews()) {
                is ApiResult.Success -> _state.update {
                    it.copy(adminReviews = rev.data.data, adminReviewCounts = rev.data.counts)
                }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val inv = client.getAdminReviewInvites()) {
                is ApiResult.Success -> _state.update { it.copy(adminInvites = inv.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val pay = client.getAdminPayments()) {
                is ApiResult.Success -> _state.update { it.copy(adminGateways = pay.data.gateways) }
                is ApiResult.Failure -> Unit
            }
        }
        launch {
            when (val conv = client.getAdminConversations()) {
                is ApiResult.Success -> _state.update { it.copy(adminConversations = conv.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
    }

    fun loadOrders() {
        viewModelScope.launch {
            when (val res = client.getOrders()) {
                is ApiResult.Success -> _state.update { it.copy(buyerOrders = res.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
    }

    fun loadAdminData() {
        loadWorkspaceData()
    }

    // --- Client / Customer Actions ---

    fun cancelBuyerOrder(orderNumber: String) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.cancelOrder(orderNumber)) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message.ifBlank { "Order cancelled." })
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun updateAccountProfile(name: String, email: String) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.updateProfile(name.trim(), email.trim())) {
                is ApiResult.Success -> {
                    _state.update { st ->
                        st.copy(
                            busyAction = false,
                            user = res.data.user ?: st.user?.copy(name = name.trim(), email = email.trim()),
                        )
                    }
                    showToast(res.data.message.ifBlank { "Profile updated." })
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun createUserPost(title: String, excerpt: String, body: String, publishNow: Boolean, onDone: () -> Unit) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.createDashboardPost(title.trim(), excerpt.trim(), body.trim(), publishNow)) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message.ifBlank { if (publishNow) "Article published!" else "Draft saved." })
                    loadWorkspaceData()
                    loadPosts()
                    onDone()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun publishUserPost(id: Int) {
        viewModelScope.launch {
            when (val res = client.publishDashboardPost(id)) {
                is ApiResult.Success -> {
                    showToast(res.data.message.ifBlank { "Article published live!" })
                    loadWorkspaceData()
                    loadPosts()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    // --- Seller Studio Actions ---

    fun createSellerPackage(
        name: String,
        tagline: String,
        description: String,
        pricingModel: String,
        priceUsd: Double,
        licenseType: String,
        version: String,
        categoryId: Int?,
        status: String,
        onDone: () -> Unit,
    ) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            val cents = if (pricingModel == "free") 0 else (priceUsd * 100.0).toInt().coerceAtLeast(0)
            when (
                val res = client.createSellerProduct(
                    name = name.trim(),
                    tagline = tagline.trim(),
                    description = description.trim(),
                    pricingModel = pricingModel,
                    priceCents = cents,
                    licenseType = licenseType,
                    version = version.trim().ifBlank { "1.0.0" },
                    categoryId = categoryId,
                    status = status,
                )
            ) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message.ifBlank { "Package saved." })
                    loadWorkspaceData()
                    loadProducts()
                    onDone()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun deleteSellerPackage(id: Int) {
        viewModelScope.launch {
            when (val res = client.deleteSellerProduct(id)) {
                is ApiResult.Success -> {
                    showToast(res.data.message.ifBlank { "Package deleted." })
                    loadWorkspaceData()
                    loadProducts()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    // --- Admin Package Review, User Roles, Inquiries & Orders ---

    fun adminReviewPackage(id: Int, decision: String, notes: String = "") {
        viewModelScope.launch {
            when (val res = client.reviewSellerProduct(id, decision, notes)) {
                is ApiResult.Success -> {
                    showToast(res.data.message)
                    loadWorkspaceData()
                    loadProducts()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun adminUpdateUserRole(userId: Int, newRole: String) {
        viewModelScope.launch {
            when (val res = client.updateAdminUserRole(userId, newRole)) {
                is ApiResult.Success -> {
                    showToast(res.data.message.ifBlank { "User role updated." })
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun adminToggleSuspendUser(userId: Int) {
        viewModelScope.launch {
            when (val res = client.toggleAdminUserSuspend(userId)) {
                is ApiResult.Success -> {
                    showToast(res.data.message)
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun adminUpdateInquiryStatus(id: Int, status: String) {
        viewModelScope.launch {
            when (val res = client.updateAdminInquiry(id, status)) {
                is ApiResult.Success -> {
                    showToast(res.data.message.ifBlank { "Inquiry updated." })
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun adminVerifyManualPayment(orderNumber: String) {
        viewModelScope.launch {
            when (val res = client.verifyManualOrder(orderNumber)) {
                is ApiResult.Success -> {
                    showToast(res.data.message.ifBlank { "Manual payment verified & licenses issued!" })
                    loadWorkspaceData()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun adminModerateReview(id: Int, status: String, isVerified: Boolean, isFeatured: Boolean, reply: String) {
        viewModelScope.launch {
            when (val res = client.moderateAdminReview(id, status, isVerified, isFeatured, reply)) {
                is ApiResult.Success -> {
                    showToast(res.data.message.ifBlank { "Review updated." })
                    loadAdminData()
                    loadPortfolio()
                }
                is ApiResult.Failure -> showToast(res.message)
            }
        }
    }

    fun adminCreateInvite(name: String, email: String, company: String, project: String, onCreated: (AdminReviewInviteDto) -> Unit) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.createAdminReviewInvite(name, email, company, project)) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message)
                    loadAdminData()
                    onCreated(res.data.invite)
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun adminReplyConversation(publicId: String, reply: String) {
        if (reply.isBlank() || _state.value.adminReplying) return
        viewModelScope.launch {
            _state.update { it.copy(adminReplying = true) }
            when (val res = client.replyAdminConversation(publicId, reply.trim())) {
                is ApiResult.Success -> {
                    _state.update { it.copy(adminReplying = false) }
                    showToast("Reply sent live to customer & synced to Telegram.")
                    refreshAdminConversations()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(adminReplying = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun adminUpdateConversationStatus(publicId: String, status: String) {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.updateAdminConversationStatus(publicId, status)) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    val msg = when (status) {
                        "resolved" -> "Conversation marked resolved."
                        "ai_active" -> "Returned conversation to AI Brain."
                        else -> res.data.message.ifBlank { "Conversation status updated." }
                    }
                    showToast(msg)
                    refreshAdminConversations()
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }

    fun openAdminConversation(publicId: String) {
        _state.update { it.copy(activeAdminConversationPublicId = publicId) }
        refreshAdminConversations()
    }

    fun closeAdminConversation() {
        _state.update { it.copy(activeAdminConversationPublicId = null) }
    }

    fun setAdminSupportFilter(filter: String) {
        _state.update { it.copy(adminSupportFilter = filter) }
    }

    fun refreshAdminConversations() {
        if (_state.value.user?.isAdmin != true) return
        viewModelScope.launch {
            when (val conv = client.getAdminConversations()) {
                is ApiResult.Success -> _state.update { it.copy(adminConversations = conv.data.data) }
                is ApiResult.Failure -> Unit
            }
        }
    }

    // --- Real-Time Push & In-App Notification Center ---

    fun loadNotifications(initial: Boolean = false) {
        val currentUser = _state.value.user ?: return
        viewModelScope.launch {
            val afterId = if (initial || !notificationsBootstrapped) 0 else vault.getLastNotificationId()
            when (val res = client.getNotifications(afterId = afterId, limit = 25)) {
                is ApiResult.Success -> {
                    val payload = res.data
                    if (payload.latestId > vault.getLastNotificationId()) {
                        vault.setLastNotificationId(payload.latestId)
                    }

                    if (!notificationsBootstrapped || initial) {
                        notificationsBootstrapped = true
                        _state.update {
                            it.copy(
                                notifications = payload.data,
                                unreadNotificationsCount = payload.unreadCount,
                            )
                        }
                        return@launch
                    }

                    val fresh = payload.data
                    _state.update { st ->
                        val existingIds = st.notifications.map { it.id }.toSet()
                        val merged = (fresh.filter { it.id !in existingIds } + st.notifications).take(40)
                        st.copy(
                            notifications = merged,
                            unreadNotificationsCount = payload.unreadCount,
                            activePopupNotification = fresh.firstOrNull() ?: st.activePopupNotification,
                        )
                    }

                    if (fresh.isNotEmpty()) {
                        fresh.reversed().take(3).forEach { notif ->
                            onPushNotification?.invoke(notif)
                        }
                        // Live-refresh affected Admin & Client data panels immediately on incoming alerts
                        if (currentUser.isAdmin) {
                            if (fresh.any { it.type in setOf("chat_message", "member_chat_joined", "human_handoff") }) {
                                refreshAdminConversations()
                            }
                            if (fresh.any { it.type in setOf("new_inquiry", "new_order", "new_review") }) {
                                loadWorkspaceData()
                            }
                        } else if (fresh.any { it.type == "admin_reply" }) {
                            restoreAssistantSessionIfAny()
                        } else if (fresh.any { it.type == "payment_verified" }) {
                            loadOrders()
                        }
                    }
                }
                is ApiResult.Failure -> Unit
            }
        }
    }

    fun dismissPopupNotification() {
        _state.update { it.copy(activePopupNotification = null) }
    }

    fun markNotificationRead(id: Int) {
        _state.update { st ->
            val wasUnread = st.notifications.any { it.id == id && !it.isRead }
            st.copy(
                notifications = st.notifications.map { if (it.id == id) it.copy(isRead = true) else it },
                unreadNotificationsCount = if (wasUnread) (st.unreadNotificationsCount - 1).coerceAtLeast(0) else st.unreadNotificationsCount,
            )
        }
        viewModelScope.launch {
            client.markNotificationRead(id)
        }
    }

    fun markAllNotificationsRead() {
        _state.update { st ->
            st.copy(
                notifications = st.notifications.map { it.copy(isRead = true) },
                unreadNotificationsCount = 0,
            )
        }
        viewModelScope.launch {
            client.markAllNotificationsRead()
        }
    }

    fun handleNotificationClick(item: UserNotificationDto) {
        dismissPopupNotification()
        if (!item.isRead) markNotificationRead(item.id)
        handleDeepLinkIntent(
            section = item.payloadString("workspace_section"),
            conversationPublicId = item.payloadString("conversation_public_id"),
            targetTab = item.payloadString("target_tab"),
        )
    }

    fun handleDeepLinkIntent(section: String?, conversationPublicId: String?, targetTab: String?) {
        val currentUser = _state.value.user
        if (targetTab == "ai_brain") {
            selectTab(AppTab.AiBrain)
            return
        }
        if (currentUser?.isAdmin == true) {
            val targetSection = when {
                !section.isNullOrBlank() -> section
                !conversationPublicId.isNullOrBlank() -> "inbox"
                else -> "overview_mgmt"
            }
            openWorkspaceSection(targetSection)
            if (!conversationPublicId.isNullOrBlank()) {
                openAdminConversation(conversationPublicId)
            }
            return
        }
        if (currentUser != null && !section.isNullOrBlank()) {
            openWorkspaceSection(section)
        }
    }

    private fun startLiveNotificationsAndSupportLoop() {
        viewModelScope.launch {
            while (true) {
                delay(4000L)
                val st = _state.value
                val currentUser = st.user ?: continue
                loadNotifications(initial = !notificationsBootstrapped)
                if (
                    currentUser.isAdmin &&
                    (st.activeAdminConversationPublicId != null ||
                        (st.activeTab == AppTab.Workspace && resolvedWorkspaceSection() == "inbox"))
                ) {
                    refreshAdminConversations()
                }
            }
        }
    }

    fun adminTrainBrainNow() {
        viewModelScope.launch {
            _state.update { it.copy(busyAction = true) }
            when (val res = client.triggerAdminBrainTrain()) {
                is ApiResult.Success -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.data.message.ifBlank { "AI Brain self-training run completed." })
                }
                is ApiResult.Failure -> {
                    _state.update { it.copy(busyAction = false) }
                    showToast(res.message)
                }
            }
        }
    }
}
