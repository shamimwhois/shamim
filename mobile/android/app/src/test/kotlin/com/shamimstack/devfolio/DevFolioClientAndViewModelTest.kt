package com.shamimstack.devfolio

import com.shamimstack.devfolio.core.network.ApiResult
import com.shamimstack.devfolio.core.network.DevFolioClient
import com.shamimstack.devfolio.core.security.ApiUrlPolicy
import com.shamimstack.devfolio.core.security.MemoryTokenVault
import com.shamimstack.devfolio.core.theme.buildPalette
import kotlinx.coroutines.test.runTest
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test

class DevFolioClientAndViewModelTest {
    private lateinit var server: MockWebServer
    private lateinit var vault: MemoryTokenVault
    private lateinit var client: DevFolioClient

    @Before
    fun setUp() {
        server = MockWebServer()
        server.start()
        vault = MemoryTokenVault(server.url("/api/v1").toString().trimEnd('/'))
        client = DevFolioClient(vault)
    }

    @After
    fun tearDown() {
        server.shutdown()
    }

    @Test
    fun mobileConfigParsesThemeFeaturesAndCryptoGateways() = runTest {
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "app": {
                    "name": "DevFolio",
                    "brand_mark": "shamim",
                    "api_version": "v1",
                    "server_version": "3.9.0",
                    "currency": "USD"
                  },
                  "theme": {
                    "preset": "autonomous-emerald",
                    "radius": "balanced",
                    "layout_preset": "patch-bay-studio"
                  },
                  "features": {
                    "ai_ready": true,
                    "telegram_ready": true,
                    "enabled_gateways_count": 7,
                    "enabled_gateway_drivers": ["stripe","binance","crypto","sslcommerz","bkash","nagad","manual"],
                    "reviews_average": 4.8,
                    "reviews_count": 6
                  }
                }
                """.trimIndent(),
            ),
        )

        val result = client.getMobileConfig()
        assertTrue(result is ApiResult.Success)
        val cfg = (result as ApiResult.Success).data
        assertEquals("3.9.0", cfg.app.serverVersion)
        assertEquals("autonomous-emerald", cfg.theme.preset)
        assertTrue(cfg.features.aiReady)
        assertTrue(cfg.features.enabledGatewayDrivers.contains("binance"))
        assertTrue(cfg.features.enabledGatewayDrivers.contains("crypto"))
        assertEquals(4.8, cfg.features.reviewsAverage, 0.01)
    }

    @Test
    fun portfolioAndHelpfulVoteWorkEndToEnd() = runTest {
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "author": {
                    "name": "Md. Shamim Hossain",
                    "role": "Principal Laravel Architect",
                    "years_of_experience": 15
                  },
                  "stats": [
                    { "label": "Years Shipping", "value": "15+" }
                  ],
                  "reviews_summary": {
                    "total_reviews": 6,
                    "verified_count": 6,
                    "average_rating": 4.8,
                    "recommend_rate": 100,
                    "sub_ratings": { "quality": 5.0, "communication": 5.0, "timeliness": 4.7 },
                    "distribution": { "5": 5, "4": 1 }
                  },
                  "featured_reviews": [
                    {
                      "public_id": "rev-nordic-01",
                      "reviewer_name": "Daniel Lindqvist",
                      "reviewer_initials": "DL",
                      "rating": 5,
                      "headline": "Principal discipline",
                      "body": "Shipped with zero downtime and PHPStan Level 7.",
                      "is_verified": true,
                      "helpful_count": 19,
                      "viewer_voted": false
                    }
                  ]
                }
                """.trimIndent(),
            ),
        )
        server.enqueue(
            MockResponse().setBody(
                """{"public_id":"rev-nordic-01","helpful_count":20,"viewer_voted":true}""",
            ),
        )

        val portfolioRes = client.getPortfolio()
        assertTrue(portfolioRes is ApiResult.Success)
        val portfolio = (portfolioRes as ApiResult.Success).data
        assertEquals("Md. Shamim Hossain", portfolio.author.name)
        assertEquals(6, portfolio.reviewsSummary.totalReviews)
        assertEquals(19, portfolio.featuredReviews.first().helpfulCount)

        val voteRes = client.toggleReviewHelpful("rev-nordic-01")
        assertTrue(voteRes is ApiResult.Success)
        assertEquals(20, (voteRes as ApiResult.Success).data.helpfulCount)
        assertTrue(voteRes.data.viewerVoted)
    }

    @Test
    fun cryptoMultiChainAndBinanceCheckoutPayloadsAndRedirects() = runTest {
        vault.setAuthToken("sanctum-live-token")
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "message": "Crypto invoice ready.",
                  "redirect_url": "https://nowpayments.io/payment/?iid=998877",
                  "awaiting_manual_review": false,
                  "order": {
                    "id": 42,
                    "order_number": "ORD-2026-0042",
                    "status": "pending",
                    "formatted_total": "${'$'}149.00"
                  }
                }
                """.trimIndent(),
            ),
        )

        val res = client.initiatePayment(
            orderNumber = "ORD-2026-0042",
            gatewayDriver = "crypto",
            cryptoCurrency = "usdttrc20",
        )
        assertTrue(res is ApiResult.Success)
        val payload = (res as ApiResult.Success).data
        assertEquals("https://nowpayments.io/payment/?iid=998877", payload.redirectUrl)

        val recorded = server.takeRequest()
        assertEquals("/api/v1/orders/ORD-2026-0042/pay", recorded.path)
        assertEquals("Bearer sanctum-live-token", recorded.getHeader("Authorization"))
        val bodyStr = recorded.body.readUtf8()
        assertTrue(bodyStr.contains("\"gateway_driver\":\"crypto\""))
        assertTrue(bodyStr.contains("\"crypto_currency\":\"usdttrc20\""))
    }

    @Test
    fun aiBrainChatAndMultipartDocumentUploadForwardSessionToken() = runTest {
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "conversation": {
                    "public_id": "conv-abc",
                    "short_ref": "CONV-ABC",
                    "status": "ai_active",
                    "locale": "en",
                    "pricing_estimate": {
                      "ready": true,
                      "formatted_usd": "${'$'}4,500 - ${'$'}7,000",
                      "formatted_bdt": "৳540,000 - ৳840,000",
                      "formatted_timeline": "4-6 weeks",
                      "tier": "Growth SaaS"
                    },
                    "attachments": [
                      { "public_id": "att-1", "original_name": "spec.md", "size_bytes": 128, "scan_status": "clean" }
                    ]
                  },
                  "visitor_message": { "id": 10, "sender_type": "visitor", "body": "Uploaded spec.md" },
                  "reply_message": { "id": 11, "sender_type": "ai_agent", "sender_name": "DevFolio AI Brain", "body": "Analyzed your Laravel SaaS architecture spec." },
                  "suggested_actions": ["Approve Telegram Handoff", "Request Fixed Proposal"]
                }
                """.trimIndent(),
            ),
        )

        val uploadRes = client.uploadAssistantDocument(
            publicId = "conv-abc",
            token = "tok-secret-123",
            fileName = "spec.md",
            mimeType = "text/markdown",
            bytes = "# Laravel SaaS Spec".toByteArray(),
            note = "Architecture requirements",
        )
        assertTrue(uploadRes is ApiResult.Success)
        val data = (uploadRes as ApiResult.Success).data
        assertEquals("${'$'}4,500 - ${'$'}7,000", data.conversation.pricingEstimate?.formattedUsd)
        assertEquals("clean", data.conversation.attachments.first().scanStatus)
        assertTrue(data.visitorMessage?.isVisitor == true)
        assertTrue(data.replyMessage?.isAi == true)
        assertEquals("DevFolio AI Brain", data.replyMessage?.senderName)
        assertEquals(2, data.suggestedActions.size)

        val req = server.takeRequest()
        assertEquals("/api/v1/assistant/conversations/conv-abc/attachments", req.path)
        assertEquals("tok-secret-123", req.getHeader("X-Assistant-Token"))
        assertTrue(req.getHeader("Content-Type")?.startsWith("multipart/form-data") == true)
    }

    @Test
    fun unauthorizedResponseAutoClearsStoredSanctumToken() = runTest {
        vault.setAuthToken("expired-sanctum-token")
        server.enqueue(
            MockResponse().setResponseCode(401).setBody("""{"message":"Unauthenticated."}"""),
        )

        val res = client.getAdminPayments()
        assertTrue(res is ApiResult.Failure)
        assertEquals(401, (res as ApiResult.Failure).statusCode)
        assertEquals("Unauthenticated.", res.message)
        assertNull(vault.getAuthToken())
    }

    @Test
    fun adminInviteCreationAndGatewayListingParseCleanly() = runTest {
        vault.setAuthToken("admin-token")
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "message": "Signed invite link created.",
                  "invite": {
                    "id": 9,
                    "token": "inv-xyz",
                    "invite_url": "http://127.0.0.1:8000/reviews?invite=inv-xyz",
                    "client_name": "Marcus Vance",
                    "client_email": "marcus@example.com",
                    "status": "active"
                  }
                }
                """.trimIndent(),
            ),
        )
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "gateways": [
                    { "driver": "stripe", "display_name": "Stripe Checkout", "is_enabled": true, "is_ready": true },
                    { "driver": "binance", "display_name": "Binance Pay", "is_enabled": true, "is_ready": true },
                    { "driver": "crypto", "display_name": "Crypto Payments (Multi-Chain)", "is_enabled": true, "is_ready": true }
                  ]
                }
                """.trimIndent(),
            ),
        )

        val inviteRes = client.createAdminReviewInvite("Marcus Vance", "marcus@example.com", "FinTech", "Ledger Audit")
        assertTrue(inviteRes is ApiResult.Success)
        assertEquals("inv-xyz", (inviteRes as ApiResult.Success).data.invite.token)

        val gwRes = client.getAdminPayments()
        assertTrue(gwRes is ApiResult.Success)
        val drivers = (gwRes as ApiResult.Success).data.gateways.map { it.driver }
        assertEquals(listOf("stripe", "binance", "crypto"), drivers)
    }

    @Test
    fun themeManagerPresetsGuaranteeAccentForegroundContrastInDarkAndLight() {
        val presets = listOf(
            "autonomous-emerald",
            "whaleforge-ocean",
            "neural-violet",
            "command-amber",
            "sentinel-crimson",
            "monochrome-studio",
        )
        presets.forEach { preset ->
            val dark = buildPalette(darkTheme = true, presetId = preset)
            val light = buildPalette(darkTheme = false, presetId = preset)
            assertTrue(dark.isDark)
            assertFalse(light.isDark)
            assertNotEquals("Dark accent & fg must contrast for $preset", dark.accent, dark.accentFg)
            assertNotEquals("Light accent & fg must contrast for $preset", light.accent, light.accentFg)
            assertNotEquals("Canvas and primary text must contrast for $preset", dark.canvas, dark.textPrimary)
            assertNotEquals("Light canvas and text must contrast for $preset", light.canvas, light.textPrimary)
        }
    }

    @Test
    fun apiUrlPolicyPermitsLocalLanInDebugAndEnforcesHttpsInRelease() {
        assertTrue(ApiUrlPolicy.isAllowed("https://shamimstack.com/api/v1", allowDebugHttp = false))
        assertFalse(ApiUrlPolicy.isAllowed("http://192.168.0.107:8000/api/v1", allowDebugHttp = false))
        assertFalse(ApiUrlPolicy.isAllowed("http://127.0.0.1:8000/api/v1", allowDebugHttp = false))
        assertFalse(ApiUrlPolicy.isAllowed("https://user:pass@shamimstack.com/api/v1", allowDebugHttp = false))
        assertFalse(ApiUrlPolicy.isAllowed("https://shamimstack.com/api/v1\r\nX-Injected: 1", allowDebugHttp = false))
        assertFalse(ApiUrlPolicy.isAllowed("javascript:alert(1)", allowDebugHttp = true))
        assertTrue(ApiUrlPolicy.isAllowed("http://192.168.0.107:8000/api/v1", allowDebugHttp = true))
        assertTrue(ApiUrlPolicy.isAllowed("http://10.0.2.2:8000/api/v1", allowDebugHttp = true))
        assertTrue(ApiUrlPolicy.isAllowed("http://shamim.test/api/v1", allowDebugHttp = true))
        assertFalse(ApiUrlPolicy.isAllowed("http://evil.example.com/api/v1", allowDebugHttp = true))
        assertEquals("http://192.168.0.107:8000/api/v1", ApiUrlPolicy.normalize("http://192.168.0.107:8000/"))
    }

    @Test
    fun mobileDevicesResponseDecodesBackendDevicesArrayCleanly() = runTest {
        vault.setAuthToken("live-user-token")
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "devices": [
                    {
                      "id": 7,
                      "platform": "android",
                      "device_name": "Pixel 9 Pro",
                      "app_version": "1.0.0",
                      "last_seen_at": "2026-12-08T00:00:00Z"
                    }
                  ]
                }
                """.trimIndent(),
            ),
        )

        val res = client.getMobileDevices()
        assertTrue(res is ApiResult.Success)
        val devices = (res as ApiResult.Success).data.devices
        assertEquals(1, devices.size)
        assertEquals("Pixel 9 Pro", devices.first().deviceName)
        assertEquals("android", devices.first().platform)
    }

    @Test
    fun presenceAndMultiRoleHiringInquirySendExpectedPayloads() = runTest {
        vault.setAuthToken("member-sanctum-token")
        server.enqueue(
            MockResponse().setBody(
                """{"visitor_is_online":true,"visitor_last_seen_at":"2026-12-08T12:00:00Z","telegram_notified":true}""",
            ),
        )
        server.enqueue(
            MockResponse().setBody(
                """{"message":"Inquiry received."}""",
            ),
        )

        val presRes = client.updateAssistantPresence("conv-member-1", "tok-abc", "online")
        assertTrue(presRes is ApiResult.Success)
        assertTrue((presRes as ApiResult.Success).data.visitorIsOnline)
        assertTrue(presRes.data.telegramNotified)
        val presReq = server.takeRequest()
        assertEquals("/api/v1/assistant/conversations/conv-member-1/presence", presReq.path)
        assertEquals("tok-abc", presReq.getHeader("X-Assistant-Token"))
        assertTrue(presReq.body.readUtf8().contains("\"state\":\"online\""))

        val hireRes = client.submitInquiry(
            name = "Nadia Karim",
            email = "nadia@fintech.io",
            company = "FinTech Labs",
            type = "hiring",
            subject = "Hiring Inquiry — System Design & Architecture",
            message = "Need a scalable multi-tenant Laravel architecture blueprint.",
            hiringRole = "system_design",
            engagementModel = "contract",
        )
        assertTrue(hireRes is ApiResult.Success)
        val hireReq = server.takeRequest()
        assertEquals("/api/v1/inquiries", hireReq.path)
        val hireBody = hireReq.body.readUtf8()
        assertTrue(hireBody.contains("\"hiring_role\":\"system_design\""))
        assertTrue(hireBody.contains("\"engagement_model\":\"contract\""))
    }

    @Test
    fun postLoginAndAuthHeadersSurviveCanonicalRedirectAndRejectCrossOriginLeak() = runTest {
        // 1. Simulate Hostinger 301 canonical redirect on POST /auth/login
        val redirectedLoginUrl = server.url("/api/v1/auth/login?canonical=1").toString()
        server.enqueue(
            MockResponse()
                .setResponseCode(301)
                .addHeader("Location", redirectedLoginUrl),
        )
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "message": "Signed in.",
                  "token": "sanctum-redirect-survived-token",
                  "user": {
                    "id": 1,
                    "name": "Shamim Admin",
                    "email": "test@example.com",
                    "role": "admin"
                  }
                }
                """.trimIndent(),
            ),
        )

        val loginRes = client.login("test@example.com", "password", "Android Pixel")
        assertTrue("Login must succeed across 301 redirect: $loginRes", loginRes is ApiResult.Success)
        assertEquals("sanctum-redirect-survived-token", (loginRes as ApiResult.Success).data.token)

        val firstReq = server.takeRequest()
        val secondReq = server.takeRequest()
        assertEquals("POST", firstReq.method)
        assertEquals("POST", secondReq.method) // MUST stay POST, never downgraded to GET (405)
        assertTrue(secondReq.body.readUtf8().contains("\"email\":\"test@example.com\""))

        // 2. Authenticated POST across 301 MUST preserve Authorization: Bearer header
        vault.setAuthToken("sanctum-redirect-survived-token")
        val redirectedReplyUrl = server.url("/api/v1/admin/automation/conversations/conv-9/reply?canonical=1").toString()
        server.enqueue(
            MockResponse()
                .setResponseCode(301)
                .addHeader("Location", redirectedReplyUrl),
        )
        server.enqueue(MockResponse().setBody("""{"message":"Reply sent."}"""))

        val replyRes = client.replyAdminConversation("conv-9", "Live support reply")
        assertTrue(replyRes is ApiResult.Success)
        val r1 = server.takeRequest()
        val r2 = server.takeRequest()
        assertEquals("POST", r1.method)
        assertEquals("POST", r2.method)
        assertEquals("Bearer sanctum-redirect-survived-token", r2.getHeader("Authorization"))
        assertTrue(r2.body.readUtf8().contains("Live support reply"))

        // 3. Cross-origin redirect to untrusted host MUST NOT be followed (no Bearer leak)
        server.enqueue(
            MockResponse()
                .setResponseCode(302)
                .addHeader("Location", "https://evil.example.com/api/v1/notifications"),
        )
        val crossOriginRes = client.getNotifications()
        assertTrue(crossOriginRes is ApiResult.Failure)
        assertEquals(302, (crossOriginRes as ApiResult.Failure).statusCode)
    }

    @Test
    fun notificationsEndpointsAndAdminSupportStatusWorkEndToEnd() = runTest {
        vault.setAuthToken("admin-live-token")
        server.enqueue(
            MockResponse().setBody(
                """
                {
                  "unread_count": 2,
                  "latest_id": 15,
                  "data": [
                    {
                      "id": 15,
                      "type": "chat_message",
                      "severity": "urgent",
                      "title": "Live Support: Farhana",
                      "body": "Need urgent help with payment setup",
                      "action_route": "/admin/automation",
                      "action_payload": {
                        "conversation_public_id": "conv-live-1",
                        "workspace_section": "inbox"
                      },
                      "is_read": false,
                      "created_at": "2026-12-08T15:00:00Z"
                    }
                  ]
                }
                """.trimIndent(),
            ),
        )
        server.enqueue(MockResponse().setBody("""{"message":"Notification marked as read."}"""))
        server.enqueue(MockResponse().setBody("""{"message":"All notifications marked as read."}"""))
        server.enqueue(MockResponse().setBody("""{"message":"Conversation status updated."}"""))

        val listRes = client.getNotifications(afterId = 10, unreadOnly = true, limit = 20)
        assertTrue(listRes is ApiResult.Success)
        val payload = (listRes as ApiResult.Success).data
        assertEquals(2, payload.unreadCount)
        assertEquals(15, payload.latestId)
        assertEquals("conv-live-1", payload.data.first().payloadString("conversation_public_id"))
        assertEquals("inbox", payload.data.first().payloadString("workspace_section"))
        val listReq = server.takeRequest()
        assertEquals("/api/v1/notifications?limit=20&after_id=10&unread_only=1", listReq.path)

        val readOne = client.markNotificationRead(15)
        assertTrue(readOne is ApiResult.Success)
        assertEquals("/api/v1/notifications/15/read", server.takeRequest().path)

        val readAll = client.markAllNotificationsRead()
        assertTrue(readAll is ApiResult.Success)
        assertEquals("/api/v1/notifications/read-all", server.takeRequest().path)

        val statusRes = client.updateAdminConversationStatus("conv-live-1", "resolved")
        assertTrue(statusRes is ApiResult.Success)
        val statusReq = server.takeRequest()
        assertEquals("PATCH", statusReq.method)
        assertEquals("/api/v1/admin/automation/conversations/conv-live-1/status", statusReq.path)
        assertTrue(statusReq.body.readUtf8().contains("\"status\":\"resolved\""))

        server.enqueue(
            MockResponse().setBody(
                """{"status":"ok","api_version":"v1","php_version":"8.5.13","laravel_version":"13.45.0","timestamp":"2026-12-08T16:00:00Z"}""",
            ),
        )
        val healthRes = client.getHealth()
        assertTrue(healthRes is ApiResult.Success)
        val h = (healthRes as ApiResult.Success).data
        assertEquals("ok", h.status)
        assertEquals("8.5.13", h.phpVersion)
        assertEquals("13.45.0", h.laravelVersion)
    }
}
