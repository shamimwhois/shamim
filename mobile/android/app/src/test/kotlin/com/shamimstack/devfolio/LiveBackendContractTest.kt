package com.shamimstack.devfolio

import com.shamimstack.devfolio.core.network.ApiResult
import com.shamimstack.devfolio.core.network.DevFolioClient
import com.shamimstack.devfolio.core.security.MemoryTokenVault
import kotlinx.coroutines.test.runTest
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test
import java.net.HttpURLConnection
import java.net.URL

/**
 * Exhaustive live Kotlin-to-Laravel wire contract test executed against http://127.0.0.1:8000/api/v1.
 * Calls EVERY DevFolioClient endpoint to catch any JSON schema, nullable field, or HTTP status mismatch.
 */
class LiveBackendContractTest {
    private fun isLocalServerAlive(): Boolean = try {
        val conn = URL("http://127.0.0.1:8000/api/v1/mobile/config").openConnection() as HttpURLConnection
        conn.connectTimeout = 1500
        conn.readTimeout = 2000
        conn.requestMethod = "GET"
        val code = conn.responseCode
        conn.disconnect()
        code == 200
    } catch (_: Throwable) {
        false
    }

    @Test
    fun liveDevFolioApiEndToEndContractAndAdminSevenGateways() = runTest {
        assumeTrue("Local DevFolio server on 127.0.0.1:8000 not running; skipping live wire test.", isLocalServerAlive())

        val vault = MemoryTokenVault("http://127.0.0.1:8000/api/v1")
        val client = DevFolioClient(vault)

        // 1. Mobile config & unauthenticated bootstrap
        val cfg = client.getMobileConfig()
        assertTrue("getMobileConfig failed: $cfg", cfg is ApiResult.Success)
        val cfgData = (cfg as ApiResult.Success).data
        assertEquals("v1", cfgData.app.apiVersion)
        assertTrue(cfgData.features.reviewsCount > 0)

        val bootGuest = client.getBootstrap()
        assertTrue("getBootstrap (guest) failed: $bootGuest", bootGuest is ApiResult.Success)

        // 2. Portfolio + verified client reviews list
        val portfolio = client.getPortfolio()
        assertTrue("getPortfolio failed: $portfolio", portfolio is ApiResult.Success)
        val portfolioData = (portfolio as ApiResult.Success).data
        assertTrue(portfolioData.author.name.isNotBlank())
        assertTrue(portfolioData.reviewsSummary.totalReviews > 0)
        assertTrue(portfolioData.featuredReviews.isNotEmpty())

        val reviews = client.getReviews()
        assertTrue("getReviews failed: $reviews", reviews is ApiResult.Success)
        assertTrue((reviews as ApiResult.Success).data.data.isNotEmpty())

        // 3. Marketplace products list + product detail
        val products = client.getProducts()
        assertTrue("getProducts failed: $products", products is ApiResult.Success)
        val productList = (products as ApiResult.Success).data.data
        assertTrue(productList.isNotEmpty())

        val firstSlug = productList.first().slug
        val prodDetail = client.getProductDetail(firstSlug)
        assertTrue("getProductDetail($firstSlug) failed: $prodDetail", prodDetail is ApiResult.Success)
        assertEquals(firstSlug, (prodDetail as ApiResult.Success).data.product.slug)

        // 4. Blog posts list + post detail
        val posts = client.getPosts()
        assertTrue("getPosts failed: $posts", posts is ApiResult.Success)
        val postList = (posts as ApiResult.Success).data.data
        assertTrue(postList.isNotEmpty())

        val firstPostSlug = postList.first().slug
        val postDetail = client.getPostDetail(firstPostSlug)
        assertTrue("getPostDetail($firstPostSlug) failed: $postDetail", postDetail is ApiResult.Success)
        assertEquals(firstPostSlug, (postDetail as ApiResult.Success).data.post.slug)

        // 5. AI Brain conversation create + fetch + document upload
        val chat = client.createAssistantConversation(locale = "en", mode = "general")
        assertTrue("createAssistantConversation failed: $chat", chat is ApiResult.Success)
        val chatData = (chat as ApiResult.Success).data
        assertTrue(chatData.sessionToken.isNotBlank())
        assertTrue(chatData.conversation.publicId.isNotBlank())

        val chatShow = client.getAssistantConversation(chatData.conversation.publicId, chatData.sessionToken)
        assertTrue("getAssistantConversation failed: $chatShow", chatShow is ApiResult.Success)

        val uploadRes = client.uploadAssistantDocument(
            publicId = chatData.conversation.publicId,
            token = chatData.sessionToken,
            fileName = "mobile-wire-check.txt",
            mimeType = "text/plain",
            bytes = "Need a Laravel 13 multi-tenant SaaS with Stripe and Binance Pay.".toByteArray(),
            note = "Automated wire verification",
        )
        assertTrue("uploadAssistantDocument failed: $uploadRes", uploadRes is ApiResult.Success)

        // 6. Real Sanctum admin login -> authenticated bootstrap -> overview -> orders -> admin panels -> logout
        val login = client.login("test@example.com", "password", "Android Live Wire Test")
        assertTrue("login failed: $login", login is ApiResult.Success)
        val loginData = (login as ApiResult.Success).data
        assertTrue(!loginData.token.isNullOrBlank())
        assertEquals("admin", loginData.user?.role)
        vault.setAuthToken(loginData.token)

        val bootAuth = client.getBootstrap()
        assertTrue("getBootstrap (auth) failed: $bootAuth", bootAuth is ApiResult.Success)
        assertEquals("admin", (bootAuth as ApiResult.Success).data.user?.role)

        val devReg = client.registerMobileDevice("Android Live Wire Test", "1.0.0")
        assertTrue("registerMobileDevice failed: $devReg", devReg is ApiResult.Success)

        val devList = client.getMobileDevices()
        assertTrue("getMobileDevices failed: $devList", devList is ApiResult.Success)
        assertTrue("Expected registered device in list", (devList as ApiResult.Success).data.devices.isNotEmpty())

        val overview = client.getWorkspaceOverview()
        assertTrue("getWorkspaceOverview failed: $overview", overview is ApiResult.Success)

        val orders = client.getOrders()
        assertTrue("getOrders failed: $orders", orders is ApiResult.Success)

        val adminPay = client.getAdminPayments()
        assertTrue("getAdminPayments failed: $adminPay", adminPay is ApiResult.Success)
        val drivers = (adminPay as ApiResult.Success).data.gateways.map { it.driver }
        assertTrue("Expected Binance Pay gateway in $drivers", drivers.contains("binance"))
        assertTrue("Expected Crypto Payments gateway in $drivers", drivers.contains("crypto"))
        assertTrue("Expected Stripe gateway in $drivers", drivers.contains("stripe"))
        assertEquals(7, drivers.size)

        val adminReviews = client.getAdminReviews()
        assertTrue("getAdminReviews failed: $adminReviews", adminReviews is ApiResult.Success)

        val adminInvites = client.getAdminReviewInvites()
        assertTrue("getAdminReviewInvites failed: $adminInvites", adminInvites is ApiResult.Success)

        val adminConvs = client.getAdminConversations()
        assertTrue("getAdminConversations failed: $adminConvs", adminConvs is ApiResult.Success)

        val adminUsers = client.getAdminUsers()
        assertTrue("getAdminUsers failed: $adminUsers", adminUsers is ApiResult.Success)
        assertTrue((adminUsers as ApiResult.Success).data.data.isNotEmpty())

        val adminInquiries = client.getAdminInquiries()
        assertTrue("getAdminInquiries failed: $adminInquiries", adminInquiries is ApiResult.Success)

        val adminOrders = client.getAdminOrders()
        assertTrue("getAdminOrders failed: $adminOrders", adminOrders is ApiResult.Success)

        val adminQueue = client.getSellerProducts("review")
        assertTrue("Admin review queue failed: $adminQueue", adminQueue is ApiResult.Success)

        val logout = client.logout()
        assertTrue("logout failed: $logout", logout is ApiResult.Success)
        vault.clearAuth()

        // 7. Seller role live wire verification (seller@example.com)
        val sellerLogin = client.login("seller@example.com", "password", "Android Seller Live Test")
        assertTrue("Seller login failed: $sellerLogin", sellerLogin is ApiResult.Success)
        val sellerData = (sellerLogin as ApiResult.Success).data
        assertEquals("seller", sellerData.user?.role)
        assertTrue(sellerData.user?.isSeller == true)
        vault.setAuthToken(sellerData.token)

        val sellerOverview = client.getSellerOverview()
        assertTrue("getSellerOverview failed: $sellerOverview", sellerOverview is ApiResult.Success)
        val sellerProds = client.getSellerProducts("mine")
        assertTrue("getSellerProducts failed: $sellerProds", sellerProds is ApiResult.Success)
        val sellerForbiddenAdmin = client.getAdminUsers()
        assertTrue("Seller must be forbidden from /admin/users", sellerForbiddenAdmin is ApiResult.Failure && sellerForbiddenAdmin.statusCode == 403)
        client.logout()
        vault.clearAuth()

        // 8. Customer / Client role live wire verification (user@example.com)
        val clientLogin = client.login("user@example.com", "password", "Android Client Live Test")
        assertTrue("Client login failed: $clientLogin", clientLogin is ApiResult.Success)
        val clientData = (clientLogin as ApiResult.Success).data
        assertEquals("user", clientData.user?.role)
        assertTrue(clientData.user?.isClient == true)
        vault.setAuthToken(clientData.token)

        val clientOverview = client.getWorkspaceOverview()
        assertTrue("Client getWorkspaceOverview failed: $clientOverview", clientOverview is ApiResult.Success)
        val clientOrders = client.getOrders()
        assertTrue("Client getOrders failed: $clientOrders", clientOrders is ApiResult.Success)
        val clientPosts = client.getDashboardPosts()
        assertTrue("Client getDashboardPosts failed: $clientPosts", clientPosts is ApiResult.Success)
        val clientForbiddenSeller = client.getSellerOverview()
        assertTrue("Client must be forbidden from /seller/overview", clientForbiddenSeller is ApiResult.Failure && clientForbiddenSeller.statusCode == 403)
        client.logout()
        vault.clearAuth()
    }
}
