package com.shamimstack.devfolio.core.network

import com.shamimstack.devfolio.core.model.*
import com.shamimstack.devfolio.core.security.ApiUrlPolicy
import com.shamimstack.devfolio.core.security.TokenVault
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.DeserializationStrategy
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.IOException
import java.net.URLEncoder
import java.util.concurrent.TimeUnit

sealed class ApiResult<out T> {
    data class Success<T>(val data: T) : ApiResult<T>()
    data class Failure(val message: String, val statusCode: Int = 0) : ApiResult<Nothing>()
}

class DevFolioClient(
    private val vault: TokenVault,
    private val http: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(35, TimeUnit.SECONDS)
        .writeTimeout(35, TimeUnit.SECONDS)
        .build(),
) {
    val json = Json {
        ignoreUnknownKeys = true
        coerceInputValues = true
        explicitNulls = false
        isLenient = true
    }

    private val jsonMediaType = "application/json; charset=utf-8".toMediaType()

    // Handle canonical apex <-> www redirects explicitly so HTTP 301/302 NEVER turns POST into GET
    // (which caused 405 Method Not Allowed on login) and NEVER strips Authorization Bearer headers.
    private val safeHttp: OkHttpClient = http.newBuilder()
        .followRedirects(false)
        .followSslRedirects(false)
        .build()

    private fun baseUrl(): String = vault.getApiBaseUrl().trimEnd('/')

    private fun urlEncode(value: String): String = URLEncoder.encode(value, "UTF-8")

    private fun pathSegment(value: String): String =
        URLEncoder.encode(value.trim(), "UTF-8").replace("+", "%20")

    private fun isSafeCanonicalRedirect(fromUrl: String, toUrl: String): Boolean {
        val from = fromUrl.toHttpUrlOrNull() ?: return false
        val to = toUrl.toHttpUrlOrNull() ?: return false
        if (to.username.isNotEmpty() || to.password.isNotEmpty()) return false
        // Never downgrade HTTPS -> HTTP
        if (from.scheme == "https" && to.scheme != "https") return false
        if (to.scheme != "https" && to.scheme != "http") return false
        val fromHost = from.host.lowercase().removePrefix("www.")
        val toHost = to.host.lowercase().removePrefix("www.")
        if (fromHost != toHost) return false
        if (to.scheme == "https") {
            return ApiUrlPolicy.isAllowed(to.toString(), allowDebugHttp = false)
        }
        // In local HTTP dev/test mode, allow only exact same host or explicitly allowed debug HTTP hosts
        return from.host.equals(to.host, ignoreCase = true) ||
            ApiUrlPolicy.isAllowed(to.toString(), allowDebugHttp = true)
    }

    private fun extractApiBaseUrl(resolvedUrl: String): String? {
        val parsed = resolvedUrl.toHttpUrlOrNull() ?: return null
        val path = parsed.encodedPath
        val apiIdx = path.indexOf("/api/v1")
        if (apiIdx < 0) return null
        val portSuffix = if (
            (parsed.scheme == "https" && parsed.port != 443) ||
            (parsed.scheme == "http" && parsed.port != 80)
        ) ":${parsed.port}" else ""
        return "${parsed.scheme}://${parsed.host}$portSuffix/api/v1"
    }

    private fun buildRequest(
        url: String,
        method: String,
        body: RequestBody?,
        extraHeaders: Map<String, String>,
    ): Request {
        val builder = Request.Builder()
            .url(url)
            .header("Accept", "application/json")

        vault.getAuthToken()?.let { token ->
            builder.header("Authorization", "Bearer $token")
        }

        extraHeaders.forEach { (k, v) -> builder.header(k, v) }

        when (method) {
            "GET" -> builder.get()
            "POST" -> builder.post(body ?: "{}".toRequestBody(jsonMediaType))
            "PUT" -> builder.put(body ?: "{}".toRequestBody(jsonMediaType))
            "PATCH" -> builder.patch(body ?: "{}".toRequestBody(jsonMediaType))
            "DELETE" -> if (body != null) builder.delete(body) else builder.delete()
            else -> builder.get()
        }
        return builder.build()
    }

    private suspend fun <T> execute(
        method: String,
        path: String,
        deserializer: DeserializationStrategy<T>,
        jsonBody: JsonObject? = null,
        extraHeaders: Map<String, String> = emptyMap(),
    ): ApiResult<T> = withContext(Dispatchers.IO) {
        try {
            val payloadBytes = jsonBody?.toString()
            var targetUrl = "${baseUrl()}$path"
            var hop = 0

            while (true) {
                val body = payloadBytes?.toRequestBody(jsonMediaType)
                val req = buildRequest(targetUrl, method, body, extraHeaders)
                safeHttp.newCall(req).execute().use { response ->
                    val code = response.code
                    if (code in setOf(301, 302, 303, 307, 308) && hop < 2) {
                        val location = response.header("Location")?.trim().orEmpty()
                        val nextUrl = response.request.url.resolve(location)?.toString()
                        if (nextUrl != null && isSafeCanonicalRedirect(targetUrl, nextUrl)) {
                            extractApiBaseUrl(nextUrl)?.let { canonicalBase ->
                                if (!canonicalBase.equals(baseUrl(), ignoreCase = true)) {
                                    vault.setApiBaseUrl(canonicalBase)
                                }
                            }
                            targetUrl = nextUrl
                            hop++
                            return@use
                        }
                    }

                    val raw = response.body?.string().orEmpty()
                    val isAuthEndpoint = path.startsWith("/auth/login") || path.startsWith("/auth/register")
                    if (code == 401 && !isAuthEndpoint && vault.getAuthToken() != null && raw.trimStart().startsWith("{")) {
                        vault.clearAuth()
                    }
                    if (!response.isSuccessful) {
                        return@withContext ApiResult.Failure(extractErrorMessage(raw, code), code)
                    }
                    val parsed = json.decodeFromString(deserializer, raw)
                    return@withContext ApiResult.Success(parsed)
                }
            }
            @Suppress("UNREACHABLE_CODE")
            ApiResult.Failure("Redirect loop detected while contacting server.")
        } catch (e: IOException) {
            ApiResult.Failure("Network error: ${e.message ?: "Unable to reach ShamimStack API."}")
        } catch (e: Throwable) {
            ApiResult.Failure("Client error: ${e.message ?: "Unexpected response."}")
        }
    }

    private fun extractErrorMessage(raw: String, code: Int): String {
        return try {
            val obj = json.parseToJsonElement(raw) as? JsonObject
            val errorsObj = obj?.get("errors") as? JsonObject
            if (errorsObj != null) {
                for (entry in errorsObj.values) {
                    val arr = entry as? kotlinx.serialization.json.JsonArray
                    val first = (arr?.firstOrNull() as? JsonPrimitive)?.content
                    if (!first.isNullOrBlank()) return first
                }
            }
            val msg = (obj?.get("message") as? JsonPrimitive)?.content
            if (!msg.isNullOrBlank()) msg else "Request failed (HTTP $code)"
        } catch (_: Throwable) {
            "Request failed (HTTP $code)"
        }
    }

    // --- Public & Bootstrap ---

    suspend fun probeEndpoint(candidateBaseUrl: String): Boolean = withContext(Dispatchers.IO) {
        val clean = candidateBaseUrl.trim().trimEnd('/')
        if (clean.isBlank()) return@withContext false
        val probeClient = http.newBuilder()
            .connectTimeout(2500, TimeUnit.MILLISECONDS)
            .readTimeout(2500, TimeUnit.MILLISECONDS)
            .build()
        try {
            val req = Request.Builder()
                .url("$clean/mobile/config")
                .header("Accept", "application/json")
                .get()
                .build()
            probeClient.newCall(req).execute().use { resp -> resp.isSuccessful }
        } catch (_: Throwable) {
            false
        }
    }

    suspend fun getHealth(): ApiResult<HealthResponseDto> =
        execute("GET", "/health", HealthResponseDto.serializer())

    suspend fun getMobileConfig(): ApiResult<MobileConfigResponse> =
        execute("GET", "/mobile/config", MobileConfigResponse.serializer())

    suspend fun getBootstrap(): ApiResult<BootstrapResponseDto> =
        execute("GET", "/bootstrap", BootstrapResponseDto.serializer())

    suspend fun getPortfolio(): ApiResult<PortfolioResponseDto> =
        execute("GET", "/portfolio", PortfolioResponseDto.serializer())

    suspend fun submitInquiry(
        name: String,
        email: String,
        company: String,
        type: String,
        subject: String,
        message: String,
        hiringRole: String? = null,
        engagementModel: String? = null,
    ): ApiResult<SimpleMessageResponseDto> = execute(
        "POST",
        "/inquiries",
        SimpleMessageResponseDto.serializer(),
        buildJsonObject {
            put("name", name)
            put("email", email)
            if (company.isNotBlank()) put("company", company)
            put("type", type)
            if (!hiringRole.isNullOrBlank()) put("hiring_role", hiringRole)
            if (!engagementModel.isNullOrBlank()) put("engagement_model", engagementModel)
            put("subject", subject)
            put("message", message)
        },
    )

    // --- Customer Satisfaction & Verified Reviews ---

    suspend fun getReviews(
        category: String = "",
        sort: String = "featured",
        query: String = "",
    ): ApiResult<ReviewsListResponseDto> {
        val params = mutableListOf("sort=${urlEncode(sort)}")
        if (category.isNotBlank()) params.add("category=${urlEncode(category)}")
        if (query.isNotBlank()) params.add("q=${urlEncode(query)}")
        return execute("GET", "/reviews?${params.joinToString("&")}", ReviewsListResponseDto.serializer())
    }

    suspend fun toggleReviewHelpful(publicId: String): ApiResult<HelpfulVoteResponseDto> =
        execute("POST", "/reviews/${pathSegment(publicId)}/helpful", HelpfulVoteResponseDto.serializer())

    suspend fun submitReview(
        reviewerName: String,
        reviewerEmail: String?,
        reviewerRole: String?,
        reviewerCompany: String?,
        serviceCategory: String,
        projectTitle: String?,
        rating: Int,
        qualityRating: Int,
        communicationRating: Int,
        timelinessRating: Int,
        wouldRecommend: Boolean,
        headline: String,
        body: String,
        orderNumber: String? = null,
        productId: Int? = null,
        inviteToken: String? = null,
        conversationPublicId: String? = null,
        assistantToken: String? = null,
    ): ApiResult<ReviewSubmitResponseDto> {
        val headers = if (!assistantToken.isNullOrBlank()) mapOf("X-Assistant-Token" to assistantToken) else emptyMap()
        return execute(
            "POST",
            "/reviews",
            ReviewSubmitResponseDto.serializer(),
            buildJsonObject {
                put("reviewer_name", reviewerName)
                if (!reviewerEmail.isNullOrBlank()) put("reviewer_email", reviewerEmail)
                if (!reviewerRole.isNullOrBlank()) put("reviewer_role", reviewerRole)
                if (!reviewerCompany.isNullOrBlank()) put("reviewer_company", reviewerCompany)
                put("service_category", serviceCategory)
                if (!projectTitle.isNullOrBlank()) put("project_title", projectTitle)
                put("rating", rating)
                put("quality_rating", qualityRating)
                put("communication_rating", communicationRating)
                put("timeliness_rating", timelinessRating)
                put("would_recommend", wouldRecommend)
                put("headline", headline)
                put("body", body)
                if (!orderNumber.isNullOrBlank()) put("order_number", orderNumber)
                if (productId != null) put("product_id", productId)
                if (!inviteToken.isNullOrBlank()) put("invite_token", inviteToken)
                if (!conversationPublicId.isNullOrBlank()) put("conversation_public_id", conversationPublicId)
            },
            extraHeaders = headers,
        )
    }

    // --- Marketplace, Orders & 7-Gateway Checkout ---

    suspend fun getProducts(query: String = "", pricing: String = ""): ApiResult<ProductsListResponseDto> {
        val params = mutableListOf<String>()
        if (query.isNotBlank()) params.add("q=${urlEncode(query)}")
        if (pricing.isNotBlank()) params.add("pricing=${urlEncode(pricing)}")
        val suffix = if (params.isEmpty()) "" else "?${params.joinToString("&")}"
        return execute("GET", "/products$suffix", ProductsListResponseDto.serializer())
    }

    suspend fun getProductDetail(slug: String): ApiResult<ProductDetailResponseDto> =
        execute("GET", "/products/${pathSegment(slug)}", ProductDetailResponseDto.serializer())

    suspend fun createOrder(flow: String, productId: Int): ApiResult<CreateOrderResponseDto> = execute(
        "POST",
        "/orders",
        CreateOrderResponseDto.serializer(),
        buildJsonObject {
            put("flow", flow)
            put("product_ids", kotlinx.serialization.json.JsonArray(listOf(JsonPrimitive(productId))))
        },
    )

    suspend fun getOrders(): ApiResult<OrdersListResponseDto> =
        execute("GET", "/orders", OrdersListResponseDto.serializer())

    suspend fun getOrderDetail(orderNumber: String): ApiResult<OrderDetailResponseDto> =
        execute("GET", "/orders/${pathSegment(orderNumber)}", OrderDetailResponseDto.serializer())

    suspend fun initiatePayment(
        orderNumber: String,
        gatewayDriver: String,
        billingPhone: String? = null,
        manualReference: String? = null,
        manualSender: String? = null,
        cryptoCurrency: String? = null,
    ): ApiResult<PayInitiationResponseDto> = execute(
        "POST",
        "/orders/${pathSegment(orderNumber)}/pay",
        PayInitiationResponseDto.serializer(),
        buildJsonObject {
            put("gateway_driver", gatewayDriver)
            if (!billingPhone.isNullOrBlank()) put("billing_phone", billingPhone)
            if (!manualReference.isNullOrBlank()) put("manual_reference", manualReference)
            if (!manualSender.isNullOrBlank()) put("manual_sender", manualSender)
            if (!cryptoCurrency.isNullOrBlank()) put("crypto_currency", cryptoCurrency)
        },
    )

    // --- Technical Blog ---

    suspend fun getPosts(
        query: String = "",
        categorySlug: String = "",
        tagSlug: String = "",
    ): ApiResult<PostsListResponseDto> {
        val params = mutableListOf<String>()
        if (query.isNotBlank()) params.add("q=${urlEncode(query)}")
        if (categorySlug.isNotBlank()) params.add("category=${urlEncode(categorySlug)}")
        if (tagSlug.isNotBlank()) params.add("tag=${urlEncode(tagSlug)}")
        val suffix = if (params.isEmpty()) "" else "?${params.joinToString("&")}"
        return execute("GET", "/posts$suffix", PostsListResponseDto.serializer())
    }

    suspend fun getPostDetail(slug: String): ApiResult<PostDetailResponseDto> =
        execute("GET", "/posts/${pathSegment(slug)}", PostDetailResponseDto.serializer())

    suspend fun createPostComment(slug: String, body: String): ApiResult<PostCommentCreateResponseDto> =
        execute(
            "POST",
            "/posts/${pathSegment(slug)}/comments",
            PostCommentCreateResponseDto.serializer(),
            buildJsonObject { put("body", body) },
        )

    // --- Self-Learning AI Brain & Telegram Handoff ---

    suspend fun createAssistantConversation(
        locale: String = "en",
        mode: String = "general",
        visitorName: String? = null,
        visitorEmail: String? = null,
        visitorCompany: String? = null,
        clientPhone: String? = null,
        projectType: String = "general",
        requireCustomerInfo: Boolean = false,
    ): ApiResult<AssistantCreateResponseDto> =
        execute(
            "POST",
            "/assistant/conversations",
            AssistantCreateResponseDto.serializer(),
            buildJsonObject {
                put("locale", locale)
                put("mode", mode)
                put("project_type", projectType)
                if (requireCustomerInfo) put("require_customer_info", true)
                if (!visitorName.isNullOrBlank()) put("visitor_name", visitorName.trim())
                if (!visitorEmail.isNullOrBlank()) put("visitor_email", visitorEmail.trim())
                if (!visitorCompany.isNullOrBlank()) put("visitor_company", visitorCompany.trim())
                if (!clientPhone.isNullOrBlank()) put("client_phone", clientPhone.trim())
            },
        )

    suspend fun updateAssistantCustomerInfo(
        publicId: String,
        token: String,
        visitorName: String,
        visitorEmail: String,
        visitorCompany: String? = null,
        clientPhone: String? = null,
        projectType: String? = null,
        locale: String? = null,
    ): ApiResult<AssistantIntakeResponseDto> =
        execute(
            "POST",
            "/assistant/conversations/${pathSegment(publicId)}/intake",
            AssistantIntakeResponseDto.serializer(),
            buildJsonObject {
                put("visitor_name", visitorName.trim())
                put("visitor_email", visitorEmail.trim())
                put("visitor_company", visitorCompany?.trim().orEmpty())
                put("client_phone", clientPhone?.trim().orEmpty())
                if (!projectType.isNullOrBlank()) put("project_type", projectType)
                if (!locale.isNullOrBlank()) put("locale", locale)
            },
            extraHeaders = mapOf("X-Assistant-Token" to token),
        )

    suspend fun getAssistantConversation(publicId: String, token: String): ApiResult<AssistantShowResponseDto> =
        execute(
            "GET",
            "/assistant/conversations/${pathSegment(publicId)}",
            AssistantShowResponseDto.serializer(),
            extraHeaders = mapOf("X-Assistant-Token" to token),
        )

    suspend fun updateAssistantPresence(
        publicId: String,
        token: String,
        state: String,
    ): ApiResult<AssistantPresenceResponseDto> =
        execute(
            "POST",
            "/assistant/conversations/${pathSegment(publicId)}/presence",
            AssistantPresenceResponseDto.serializer(),
            buildJsonObject { put("state", state) },
            extraHeaders = mapOf("X-Assistant-Token" to token),
        )

    suspend fun sendAssistantMessage(publicId: String, token: String, body: String): ApiResult<AssistantSendResponseDto> =
        execute(
            "POST",
            "/assistant/conversations/${pathSegment(publicId)}/messages",
            AssistantSendResponseDto.serializer(),
            buildJsonObject { put("body", body) },
            extraHeaders = mapOf("X-Assistant-Token" to token),
        )

    suspend fun submitAssistantFeedback(
        publicId: String,
        token: String,
        messageId: Int,
        feedback: String,
    ): ApiResult<SimpleMessageResponseDto> = execute(
        "POST",
        "/assistant/conversations/${pathSegment(publicId)}/messages/$messageId/feedback",
        SimpleMessageResponseDto.serializer(),
        buildJsonObject { put("feedback", feedback) },
        extraHeaders = mapOf("X-Assistant-Token" to token),
    )

    suspend fun approveTelegramHandoff(
        publicId: String,
        token: String,
        name: String,
        email: String,
        company: String,
        reason: String,
    ): ApiResult<AssistantHandoffResponseDto> = execute(
        "POST",
        "/assistant/conversations/${pathSegment(publicId)}/handoff",
        AssistantHandoffResponseDto.serializer(),
        buildJsonObject {
            put("consent", true)
            put("visitor_name", name)
            put("visitor_email", email)
            if (company.isNotBlank()) put("visitor_company", company)
            put("project_type", "consulting")
            put("reason", reason.ifBlank { "Requested live Telegram support from Android app." })
        },
        extraHeaders = mapOf("X-Assistant-Token" to token),
    )

    suspend fun uploadAssistantDocument(
        publicId: String,
        token: String,
        fileName: String,
        mimeType: String,
        bytes: ByteArray,
        note: String = "",
    ): ApiResult<AssistantSendResponseDto> = withContext(Dispatchers.IO) {
        try {
            val multipart = MultipartBody.Builder()
                .setType(MultipartBody.FORM)
                .addFormDataPart(
                    "file",
                    fileName,
                    bytes.toRequestBody(mimeType.toMediaType()),
                )
            if (note.isNotBlank()) {
                multipart.addFormDataPart("note", note)
            }

            var targetUrl = "${baseUrl()}/assistant/conversations/${pathSegment(publicId)}/attachments"
            var hop = 0
            while (true) {
                val req = Request.Builder()
                    .url(targetUrl)
                    .header("Accept", "application/json")
                    .header("X-Assistant-Token", token)
                    .apply {
                        vault.getAuthToken()?.let { header("Authorization", "Bearer $it") }
                    }
                    .post(multipart.build())
                    .build()

                safeHttp.newCall(req).execute().use { response ->
                    val code = response.code
                    if (code in setOf(301, 302, 303, 307, 308) && hop < 2) {
                        val location = response.header("Location")?.trim().orEmpty()
                        val nextUrl = response.request.url.resolve(location)?.toString()
                        if (nextUrl != null && isSafeCanonicalRedirect(targetUrl, nextUrl)) {
                            extractApiBaseUrl(nextUrl)?.let { canonicalBase ->
                                if (!canonicalBase.equals(baseUrl(), ignoreCase = true)) {
                                    vault.setApiBaseUrl(canonicalBase)
                                }
                            }
                            targetUrl = nextUrl
                            hop++
                            return@use
                        }
                    }

                    val raw = response.body?.string().orEmpty()
                    if (!response.isSuccessful) {
                        return@withContext ApiResult.Failure(extractErrorMessage(raw, code), code)
                    }
                    return@withContext ApiResult.Success(json.decodeFromString(AssistantSendResponseDto.serializer(), raw))
                }
            }
            @Suppress("UNREACHABLE_CODE")
            ApiResult.Failure("Upload redirect loop detected.")
        } catch (e: IOException) {
            ApiResult.Failure("Upload failed: ${e.message ?: "Network error"}")
        } catch (e: Throwable) {
            ApiResult.Failure("Upload error: ${e.message ?: "Unexpected failure"}")
        }
    }

    // --- Auth & Mobile Device Registration ---

    suspend fun login(email: String, password: String, deviceName: String): ApiResult<AuthResponseDto> =
        execute(
            "POST",
            "/auth/login",
            AuthResponseDto.serializer(),
            buildJsonObject {
                put("email", email)
                put("password", password)
                put("device_name", deviceName)
            },
        )

    suspend fun register(
        name: String,
        email: String,
        password: String,
        accountType: String = "user",
        deviceName: String,
    ): ApiResult<AuthResponseDto> =
        execute(
            "POST",
            "/auth/register",
            AuthResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                put("email", email)
                put("password", password)
                put("password_confirmation", password)
                put("account_type", if (accountType == "seller") "seller" else "user")
                put("device_name", deviceName)
            },
        )

    suspend fun logout(): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/auth/logout", SimpleMessageResponseDto.serializer())

    suspend fun registerMobileDevice(deviceName: String, appVersion: String): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/account/devices",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("platform", "android")
                put("device_name", deviceName)
                put("app_version", appVersion)
            },
        )

    // --- Unified Workspace & Admin Governance ---

    suspend fun getWorkspaceOverview(): ApiResult<WorkspaceOverviewResponseDto> =
        execute("GET", "/workspace/overview", WorkspaceOverviewResponseDto.serializer())

    suspend fun getAdminReviews(status: String = "all"): ApiResult<AdminReviewsResponseDto> =
        execute("GET", "/admin/reviews?status=${urlEncode(status)}", AdminReviewsResponseDto.serializer())

    suspend fun moderateAdminReview(
        id: Int,
        status: String,
        isVerified: Boolean,
        isFeatured: Boolean,
        adminReply: String?,
    ): ApiResult<SimpleMessageResponseDto> = execute(
        "PATCH",
        "/admin/reviews/$id",
        SimpleMessageResponseDto.serializer(),
        buildJsonObject {
            put("status", status)
            put("is_verified", isVerified)
            put("is_featured", isFeatured)
            put("admin_reply", adminReply.orEmpty())
        },
    )

    suspend fun getAdminReviewInvites(): ApiResult<AdminInvitesListResponseDto> =
        execute("GET", "/admin/reviews/invites", AdminInvitesListResponseDto.serializer())

    suspend fun createAdminReviewInvite(
        clientName: String,
        clientEmail: String,
        clientCompany: String,
        projectTitle: String,
        serviceCategory: String = "custom_build",
    ): ApiResult<AdminCreateInviteResponseDto> = execute(
        "POST",
        "/admin/reviews/invites",
        AdminCreateInviteResponseDto.serializer(),
        buildJsonObject {
            put("client_name", clientName)
            put("client_email", clientEmail)
            if (clientCompany.isNotBlank()) put("client_company", clientCompany)
            if (projectTitle.isNotBlank()) put("project_title", projectTitle)
            put("service_category", serviceCategory)
            put("auto_approve", true)
            put("expires_in_days", 30)
        },
    )

    suspend fun getAdminConversations(): ApiResult<AdminConversationsResponseDto> =
        execute("GET", "/admin/automation/conversations", AdminConversationsResponseDto.serializer())

    suspend fun replyAdminConversation(publicId: String, body: String): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/automation/conversations/${pathSegment(publicId)}/reply",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("body", body) },
        )

    suspend fun updateAdminConversationStatus(publicId: String, status: String): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PATCH",
            "/admin/automation/conversations/${pathSegment(publicId)}/status",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("status", status) },
        )

    // --- Real-Time Push & In-App Notifications ---

    suspend fun getNotifications(
        afterId: Int = 0,
        unreadOnly: Boolean = false,
        limit: Int = 25,
    ): ApiResult<NotificationsResponseDto> {
        val params = mutableListOf("limit=$limit")
        if (afterId > 0) params.add("after_id=$afterId")
        if (unreadOnly) params.add("unread_only=1")
        return execute("GET", "/notifications?${params.joinToString("&")}", NotificationsResponseDto.serializer())
    }

    suspend fun markNotificationRead(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/notifications/$id/read", SimpleMessageResponseDto.serializer())

    suspend fun markAllNotificationsRead(): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/notifications/read-all", SimpleMessageResponseDto.serializer())

    suspend fun triggerAdminBrainTrain(): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/admin/automation/brain/train", SimpleMessageResponseDto.serializer())

    suspend fun getAdminPayments(): ApiResult<AdminPaymentsResponseDto> =
        execute("GET", "/admin/payments", AdminPaymentsResponseDto.serializer())

    // --- Customer / Client Commerce, Profile & Writing ---

    suspend fun cancelOrder(orderNumber: String, reason: String = "Cancelled from mobile app"): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/orders/${pathSegment(orderNumber)}/cancel",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("reason", reason) },
        )

    suspend fun updateProfile(
        name: String,
        email: String,
        currentPassword: String? = null,
    ): ApiResult<ProfileUpdateResponseDto> =
        execute(
            "PUT",
            "/account/profile",
            ProfileUpdateResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                put("email", email)
                if (!currentPassword.isNullOrBlank()) put("current_password", currentPassword)
            },
        )

    suspend fun updatePassword(
        currentPassword: String,
        newPassword: String,
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PUT",
            "/account/password",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("current_password", currentPassword)
                put("password", newPassword)
                put("password_confirmation", newPassword)
            },
        )

    suspend fun getApiTokens(): ApiResult<ApiTokensResponseDto> =
        execute("GET", "/account/tokens", ApiTokensResponseDto.serializer())

    suspend fun createApiToken(name: String, expiresInDays: Int? = 90): ApiResult<CreateApiTokenResponseDto> =
        execute(
            "POST",
            "/account/tokens",
            CreateApiTokenResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                if (expiresInDays != null) put("expires_in_days", expiresInDays)
            },
        )

    suspend fun revokeApiToken(tokenId: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/account/tokens/$tokenId", SimpleMessageResponseDto.serializer())

    suspend fun getMobileDevices(): ApiResult<MobileDevicesResponseDto> =
        execute("GET", "/account/devices", MobileDevicesResponseDto.serializer())

    suspend fun unregisterMobileDevice(deviceId: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/account/devices/$deviceId", SimpleMessageResponseDto.serializer())

    // --- Editorial Studio: Blog Articles, Blog Groups (Categories), Tags & Comments ---

    suspend fun getDashboardPosts(
        query: String = "",
        status: String = "",
        categoryId: Int? = null,
    ): ApiResult<DashboardPostsResponseDto> {
        val params = mutableListOf<String>()
        if (query.isNotBlank()) params.add("q=${urlEncode(query)}")
        if (status.isNotBlank()) params.add("status=${urlEncode(status)}")
        if (categoryId != null && categoryId > 0) params.add("category_id=$categoryId")
        val suffix = if (params.isEmpty()) "" else "?${params.joinToString("&")}"
        return execute("GET", "/dashboard/posts$suffix", DashboardPostsResponseDto.serializer())
    }

    suspend fun getDashboardPostDetail(id: Int): ApiResult<DashboardPostDetailResponseDto> =
        execute("GET", "/dashboard/posts/$id", DashboardPostDetailResponseDto.serializer())

    suspend fun createDashboardPost(
        title: String,
        excerpt: String,
        body: String,
        categoryId: Int? = null,
        tagIds: List<Int> = emptyList(),
        isFeatured: Boolean = false,
        publishNow: Boolean = false,
    ): ApiResult<DashboardPostMutationResponseDto> = execute(
        "POST",
        "/dashboard/posts",
        DashboardPostMutationResponseDto.serializer(),
        buildJsonObject {
            put("title", title)
            if (excerpt.isNotBlank()) put("excerpt", excerpt)
            put("body", body)
            if (categoryId != null && categoryId > 0) put("category_id", categoryId)
            if (tagIds.isNotEmpty()) {
                put("tag_ids", kotlinx.serialization.json.JsonArray(tagIds.map { JsonPrimitive(it) }))
            }
            put("is_featured", isFeatured)
            put("status", if (publishNow) "published" else "draft")
        },
    )

    suspend fun updateDashboardPost(
        id: Int,
        title: String,
        excerpt: String,
        body: String,
        categoryId: Int? = null,
        tagIds: List<Int> = emptyList(),
        isFeatured: Boolean = false,
        status: String? = null,
    ): ApiResult<DashboardPostMutationResponseDto> = execute(
        "PUT",
        "/dashboard/posts/$id",
        DashboardPostMutationResponseDto.serializer(),
        buildJsonObject {
            put("title", title)
            put("excerpt", excerpt)
            put("body", body)
            if (categoryId != null && categoryId > 0) put("category_id", categoryId)
            put("tag_ids", kotlinx.serialization.json.JsonArray(tagIds.map { JsonPrimitive(it) }))
            put("is_featured", isFeatured)
            if (!status.isNullOrBlank()) put("status", status)
        },
    )

    suspend fun publishDashboardPost(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/posts/$id/publish", SimpleMessageResponseDto.serializer())

    suspend fun unpublishDashboardPost(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/posts/$id/unpublish", SimpleMessageResponseDto.serializer())

    suspend fun archiveDashboardPost(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/posts/$id/archive", SimpleMessageResponseDto.serializer())

    suspend fun deleteDashboardPost(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/dashboard/posts/$id", SimpleMessageResponseDto.serializer())

    suspend fun restoreDashboardPost(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/posts/$id/restore", SimpleMessageResponseDto.serializer())

    suspend fun getEditorAiCapabilities(): ApiResult<EditorAiCapabilitiesDto> =
        execute("GET", "/dashboard/editor/ai/capabilities", EditorAiCapabilitiesDto.serializer())

    suspend fun generateEditorAiDraft(
        subject: String,
        category: String = "article",
        tone: String = "professional",
        wordCount: Int = 550,
    ): ApiResult<EditorAiGenerateResponseDto> = execute(
        "POST",
        "/dashboard/editor/ai/generate",
        EditorAiGenerateResponseDto.serializer(),
        buildJsonObject {
            put("category", category)
            put("tone", tone)
            put("subject", subject)
            put("word_count", wordCount)
        },
    )

    // Taxonomy (Blog Groups / Categories, Tags, Store Categories)
    suspend fun getTaxonomy(): ApiResult<TaxonomyResponseDto> =
        execute("GET", "/dashboard/taxonomy", TaxonomyResponseDto.serializer())

    suspend fun createBlogCategory(name: String, description: String = ""): ApiResult<CategoryMutationResponseDto> =
        execute(
            "POST",
            "/dashboard/categories",
            CategoryMutationResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                if (description.isNotBlank()) put("description", description)
            },
        )

    suspend fun updateBlogCategory(id: Int, name: String, description: String = ""): ApiResult<CategoryMutationResponseDto> =
        execute(
            "PUT",
            "/dashboard/categories/$id",
            CategoryMutationResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                put("description", description)
            },
        )

    suspend fun deleteBlogCategory(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/dashboard/categories/$id", SimpleMessageResponseDto.serializer())

    suspend fun createBlogTag(name: String): ApiResult<TagMutationResponseDto> =
        execute(
            "POST",
            "/dashboard/tags",
            TagMutationResponseDto.serializer(),
            buildJsonObject { put("name", name) },
        )

    suspend fun updateBlogTag(id: Int, name: String): ApiResult<TagMutationResponseDto> =
        execute(
            "PUT",
            "/dashboard/tags/$id",
            TagMutationResponseDto.serializer(),
            buildJsonObject { put("name", name) },
        )

    suspend fun deleteBlogTag(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/dashboard/tags/$id", SimpleMessageResponseDto.serializer())

    suspend fun createProductCategory(name: String, description: String = ""): ApiResult<ProductCategoryMutationResponseDto> =
        execute(
            "POST",
            "/dashboard/product-categories",
            ProductCategoryMutationResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                if (description.isNotBlank()) put("description", description)
            },
        )

    suspend fun updateProductCategory(id: Int, name: String, description: String = ""): ApiResult<ProductCategoryMutationResponseDto> =
        execute(
            "PUT",
            "/dashboard/product-categories/$id",
            ProductCategoryMutationResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                put("description", description)
            },
        )

    suspend fun deleteProductCategory(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/dashboard/product-categories/$id", SimpleMessageResponseDto.serializer())

    suspend fun recountTaxonomy(): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/taxonomy/recount", SimpleMessageResponseDto.serializer())

    // Comment Moderation
    suspend fun getModerationComments(status: String = ""): ApiResult<ModerationCommentsResponseDto> {
        val suffix = if (status.isNotBlank()) "?status=${urlEncode(status)}" else ""
        return execute("GET", "/dashboard/comments$suffix", ModerationCommentsResponseDto.serializer())
    }

    suspend fun approveComment(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/comments/$id/approve", SimpleMessageResponseDto.serializer())

    suspend fun rejectComment(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/dashboard/comments/$id/reject", SimpleMessageResponseDto.serializer())

    suspend fun deleteComment(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/dashboard/comments/$id", SimpleMessageResponseDto.serializer())

    // --- Seller Studio (Package Lifecycle & Storefront Telemetry) ---

    suspend fun getSellerOverview(): ApiResult<SellerOverviewDto> =
        execute("GET", "/seller/overview", SellerOverviewDto.serializer())

    suspend fun getSellerProducts(scope: String = "mine"): ApiResult<SellerProductsResponseDto> =
        execute("GET", "/seller/products?scope=${urlEncode(scope)}", SellerProductsResponseDto.serializer())

    suspend fun createSellerProduct(
        name: String,
        tagline: String,
        description: String,
        pricingModel: String,
        priceCents: Int,
        licenseType: String,
        version: String,
        categoryId: Int?,
        status: String,
    ): ApiResult<SellerProductMutationResponseDto> = execute(
        "POST",
        "/seller/products",
        SellerProductMutationResponseDto.serializer(),
        buildJsonObject {
            put("name", name)
            put("tagline", tagline)
            put("description", description)
            put("pricing_model", pricingModel)
            put("price_cents", if (pricingModel == "free") 0 else priceCents)
            put("currency", "USD")
            put("license_type", licenseType)
            put("version", version)
            if (categoryId != null) put("product_category_id", categoryId)
            put("status", status)
        },
    )

    suspend fun deleteSellerProduct(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/seller/products/$id", SimpleMessageResponseDto.serializer())

    suspend fun reviewSellerProduct(
        id: Int,
        decision: String,
        reviewNotes: String = "",
    ): ApiResult<SellerProductMutationResponseDto> = execute(
        "POST",
        "/seller/products/$id/review",
        SellerProductMutationResponseDto.serializer(),
        buildJsonObject {
            put("decision", decision)
            if (reviewNotes.isNotBlank()) put("review_notes", reviewNotes)
        },
    )

    // --- Admin Users, Roles, Inquiries, Platform Orders, Gateways, Portfolio CMS, AI Brain & Settings ---

    suspend fun getAdminUsers(): ApiResult<AdminUsersResponseDto> =
        execute("GET", "/admin/users", AdminUsersResponseDto.serializer())

    suspend fun createAdminUser(
        name: String,
        email: String,
        password: String,
        role: String,
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/users",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                put("email", email)
                put("password", password)
                put("role", role)
            },
        )

    suspend fun updateAdminUserRole(userId: Int, role: String): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PATCH",
            "/admin/users/$userId/role",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("role", role) },
        )

    suspend fun toggleAdminUserSuspend(userId: Int): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/admin/users/$userId/suspend", SimpleMessageResponseDto.serializer())

    suspend fun deleteAdminUser(userId: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/users/$userId", SimpleMessageResponseDto.serializer())

    suspend fun getAdminRbac(): ApiResult<RbacMatrixResponseDto> =
        execute("GET", "/admin/rbac", RbacMatrixResponseDto.serializer())

    suspend fun updateAdminRbacRole(role: String, permissions: List<String>): ApiResult<RbacMatrixResponseDto> =
        execute(
            "PUT",
            "/admin/rbac/roles/${pathSegment(role)}",
            RbacMatrixResponseDto.serializer(),
            buildJsonObject {
                put("permissions", kotlinx.serialization.json.JsonArray(permissions.map { JsonPrimitive(it) }))
            },
        )

    suspend fun resetAdminRbac(): ApiResult<RbacMatrixResponseDto> =
        execute("POST", "/admin/rbac/reset", RbacMatrixResponseDto.serializer())

    suspend fun getAdminInquiries(): ApiResult<AdminInquiriesResponseDto> =
        execute("GET", "/admin/inquiries", AdminInquiriesResponseDto.serializer())

    suspend fun updateAdminInquiry(id: Int, status: String, notes: String = ""): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PATCH",
            "/admin/inquiries/$id",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("status", status)
                if (notes.isNotBlank()) put("admin_notes", notes)
            },
        )

    suspend fun deleteAdminInquiry(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/inquiries/$id", SimpleMessageResponseDto.serializer())

    suspend fun deleteAdminReview(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/reviews/$id", SimpleMessageResponseDto.serializer())

    suspend fun deleteAdminReviewInvite(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/reviews/invites/$id", SimpleMessageResponseDto.serializer())

    suspend fun getAdminOrders(): ApiResult<OrdersListResponseDto> =
        execute("GET", "/admin/orders", OrdersListResponseDto.serializer())

    suspend fun verifyManualOrder(orderNumber: String): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/admin/orders/${pathSegment(orderNumber)}/verify-manual", SimpleMessageResponseDto.serializer())

    suspend fun refundAdminOrder(orderNumber: String, reason: String = "Refunded via mobile admin"): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/orders/${pathSegment(orderNumber)}/refund",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("reason", reason) },
        )

    suspend fun cancelAdminOrder(orderNumber: String, reason: String = "Cancelled via mobile admin"): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/orders/${pathSegment(orderNumber)}/cancel",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("reason", reason) },
        )

    suspend fun updateAdminPaymentGateway(
        driver: String,
        isEnabled: Boolean,
        mode: String,
        description: String? = null,
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PUT",
            "/admin/payments/${pathSegment(driver)}",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("is_enabled", isEnabled)
                put("mode", mode)
                if (description != null) put("description", description)
            },
        )

    // Portfolio CMS
    suspend fun getAdminPortfolioCms(): ApiResult<PortfolioCmsResponseDto> =
        execute("GET", "/admin/portfolio", PortfolioCmsResponseDto.serializer())

    suspend fun updateAdminPortfolioProfile(profile: PortfolioProfileCmsDto): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PUT",
            "/admin/portfolio/profile",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("name", profile.name)
                put("short_name", profile.shortName.ifBlank { profile.name.take(20) })
                put("role", profile.role)
                put("tagline", profile.tagline)
                put("location", profile.location)
                put("years_of_experience", profile.yearsOfExperience.coerceIn(1, 60))
                put("bio", profile.bio)
                put("long_bio", profile.longBio.ifBlank { profile.bio })
                put("work_preference", profile.workPreference.ifBlank { "Remote / Contract" })
                put("timezone", profile.timezone.ifBlank { "UTC+6" })
                put("response_sla", profile.responseSla.ifBlank { "Under 12 hours" })
                put("availability_status", profile.availabilityStatus)
                put("availability_text", profile.availabilityText)
                profile.email?.takeIf { it.isNotBlank() }?.let { put("email", it) }
                profile.githubUrl?.takeIf { it.isNotBlank() }?.let { put("github_url", it) }
                profile.linkedinUrl?.takeIf { it.isNotBlank() }?.let { put("linkedin_url", it) }
            },
        )

    suspend fun createAdminPortfolioProject(
        name: String,
        role: String,
        metric: String,
        scale: String,
        summary: String,
        outcome: String,
        stack: List<String>,
        liveUrl: String? = null,
        repoUrl: String? = null,
        isFeatured: Boolean = true,
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/portfolio/projects",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("name", name)
                put("role", role)
                put("metric", metric)
                put("scale", scale)
                put("summary", summary)
                put("outcome", outcome)
                put("stack", kotlinx.serialization.json.JsonArray(stack.map { JsonPrimitive(it) }))
                if (!liveUrl.isNullOrBlank()) put("live_url", liveUrl)
                if (!repoUrl.isNullOrBlank()) put("repo_url", repoUrl)
                put("is_featured", isFeatured)
                put("is_published", true)
            },
        )

    suspend fun deleteAdminPortfolioProject(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/portfolio/projects/$id", SimpleMessageResponseDto.serializer())

    suspend fun createAdminPortfolioHighlight(
        kind: String,
        title: String,
        summary: String,
        badge: String = "",
        metric: String = "",
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/portfolio/highlights",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("kind", kind)
                put("title", title)
                if (summary.isNotBlank()) put("summary", summary)
                if (badge.isNotBlank()) put("badge", badge)
                if (metric.isNotBlank()) put("metric", metric)
                put("is_published", true)
            },
        )

    suspend fun deleteAdminPortfolioHighlight(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/portfolio/highlights/$id", SimpleMessageResponseDto.serializer())

    // AI Brain Knowledge Base & Telegram Controls
    suspend fun getAdminBrainOverview(): ApiResult<AiBrainOverviewDto> =
        execute("GET", "/admin/automation/brain", AiBrainOverviewDto.serializer())

    suspend fun createAdminBrainEntry(
        category: String,
        title: String,
        content: String,
        keywords: List<String>,
        status: String = "approved",
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/automation/brain/entries",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("category", category)
                put("title", title)
                put("content", content)
                if (keywords.isNotEmpty()) {
                    put("trigger_keywords", kotlinx.serialization.json.JsonArray(keywords.map { JsonPrimitive(it) }))
                }
                put("status", status)
            },
        )

    suspend fun updateAdminBrainEntryStatus(id: Int, status: String): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PUT",
            "/admin/automation/brain/entries/$id",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject { put("status", status) },
        )

    suspend fun deleteAdminBrainEntry(id: Int): ApiResult<SimpleMessageResponseDto> =
        execute("DELETE", "/admin/automation/brain/entries/$id", SimpleMessageResponseDto.serializer())

    suspend fun syncAdminTelegram(): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/admin/automation/telegram/sync", SimpleMessageResponseDto.serializer())

    suspend fun sendAdminTelegramTest(): ApiResult<SimpleMessageResponseDto> =
        execute("POST", "/admin/automation/telegram/test", SimpleMessageResponseDto.serializer())

    // Site Settings, Announcement Banner, Cache Flush, Diagnostics & Audit Logs
    suspend fun getAdminSettings(): ApiResult<AdminSettingsResponseDto> =
        execute("GET", "/admin/settings", AdminSettingsResponseDto.serializer())

    suspend fun updateAdminSettings(settings: AdminSiteSettingsDto): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PUT",
            "/admin/settings",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("brand_name", settings.brandName)
                put("brand_mark", settings.brandMark)
                put("availability_status", settings.availabilityStatus)
                put("availability_text", settings.availabilityText)
                put("work_preference", settings.workPreference.ifBlank { "Remote / Contract" })
                put("timezone", settings.timezone.ifBlank { "UTC+6" })
                put("response_sla", settings.responseSla.ifBlank { "Under 12 hours" })
                put("cv_mode", settings.cvMode.ifBlank { "resume" })
                settings.cvExternalUrl?.takeIf { it.isNotBlank() }?.let { put("cv_external_url", it) }
                put("currency", settings.currency.ifBlank { "USD" })
                put("tax_rate_bps", settings.taxRateBps.coerceIn(0, 5000))
                put("business_name", settings.businessName.ifBlank { settings.brandName })
                put("billing_email", settings.billingEmail.ifBlank { "hello@shamimstack.com" })
                put("business_address", settings.businessAddress)
                put("tax_id", settings.taxId)
                put("invoice_footer", settings.invoiceFooter)
            },
        )

    suspend fun updateAdminAnnouncement(
        enabled: Boolean,
        text: String,
        ctaLabel: String,
        ctaUrl: String,
        tone: String,
    ): ApiResult<SimpleMessageResponseDto> =
        execute(
            "PUT",
            "/admin/settings/announcement",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("enabled", enabled)
                put("text", text)
                put("cta_label", ctaLabel)
                put("cta_url", ctaUrl)
                put("tone", tone)
            },
        )

    suspend fun flushAdminCache(): ApiResult<SimpleMessageResponseDto> =
        execute(
            "POST",
            "/admin/cache/flush",
            SimpleMessageResponseDto.serializer(),
            buildJsonObject {
                put("content_cache", true)
                put("og_cache", true)
            },
        )

    suspend fun getAdminDiagnostics(): ApiResult<SystemDiagnosticsResponseDto> =
        execute("GET", "/admin/system/diagnostics", SystemDiagnosticsResponseDto.serializer())

    suspend fun getAdminAuditLogs(): ApiResult<AuditLogsResponseDto> =
        execute("GET", "/admin/audit-logs", AuditLogsResponseDto.serializer())
}
