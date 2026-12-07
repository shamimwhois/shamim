package com.shamimstack.devfolio.ui.screens

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.BuildConfig
import com.shamimstack.devfolio.core.model.AdminCustomerReviewDto
import com.shamimstack.devfolio.core.model.OrderDto
import com.shamimstack.devfolio.core.model.ProductCategoryDto
import com.shamimstack.devfolio.core.model.SellerProductDto
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppTab
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WorkspaceScreen(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current
    val user = state.user

    if (user == null) {
        AuthCardScreen(state = state, vm = vm)
        return
    }

    val defaultSection = remember(user.id, user.role) {
        when {
            user.isAdmin -> "admin_overview"
            user.isSeller -> "seller_overview"
            else -> "client_home"
        }
    }
    var section by remember(user.id, user.role) { mutableStateOf(defaultSection) }

    // Modal sheet states
    var reviewOrderTarget by remember { mutableStateOf<OrderDto?>(null) }
    var moderateTarget by remember { mutableStateOf<AdminCustomerReviewDto?>(null) }
    var showCreatePackageSheet by remember { mutableStateOf(false) }
    var showCreatePostSheet by remember { mutableStateOf(false) }
    var deletePackageTarget by remember { mutableStateOf<SellerProductDto?>(null) }
    var rejectPackageTarget by remember { mutableStateOf<SellerProductDto?>(null) }

    // Invite form state (Admin)
    var invName by remember { mutableStateOf("") }
    var invEmail by remember { mutableStateOf("") }
    var invCompany by remember { mutableStateOf("") }
    var invProject by remember { mutableStateOf("") }

    // Profile form state
    var profileName by remember(user.name) { mutableStateOf(user.name) }
    var profileEmail by remember(user.email) { mutableStateOf(user.email) }

    val replyDrafts = remember { mutableStateMapOf<String, String>() }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // Role-Adaptive Identity Header
        item {
            val roleTone = when {
                user.isAdmin -> PillTone.Accent
                user.isSeller -> PillTone.Amber
                else -> PillTone.Neutral
            }
            DevFolioCard(accentBorder = true) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(modifier = Modifier.weight(1f)) {
                        Row(
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            Text(user.name, style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
                            StatusPill(user.displayRoleLabel, roleTone)
                        }
                        Spacer(Modifier.height(2.dp))
                        Text(user.email, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        Spacer(Modifier.height(4.dp))
                        Text(
                            text = when {
                                user.isAdmin -> "Platform Governance · Seller Queue · Users · Payments · AI Brain"
                                user.isSeller -> "Seller Studio · Package Publishing · Revenue · Articles"
                                else -> "Customer / Client Portal · Orders · Licenses · Writing"
                            },
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                        )
                    }
                    OutlinedButton(onClick = { vm.signOut() }, border = BorderStroke(1.dp, p.borderStrong)) {
                        Text("Sign Out", fontSize = 12.sp, color = p.textPrimary)
                    }
                }
            }
        }

        // Strict Role-Scoped Section Rail
        item {
            val sections = buildList {
                when {
                    user.isAdmin -> {
                        add("admin_overview" to "Admin KPIs")
                        add("admin_pkg_queue" to "Pkg Queue (${state.adminReviewQueueProducts.size})")
                        add("admin_users" to "Users (${state.adminUsers.size})")
                        add("admin_reviews" to "Reviews (${state.adminReviewCounts.pending})")
                        add("admin_inquiries" to "Inquiries (${state.adminInquiries.size})")
                        add("admin_inbox" to "AI & Telegram")
                        add("admin_payments" to "Gateways (${state.adminGateways.size})")
                        add("admin_orders" to "All Orders (${state.adminOrders.size})")
                        add("profile" to "Profile")
                    }
                    user.isSeller -> {
                        add("seller_overview" to "Seller Studio")
                        add("seller_packages" to "My Packages (${state.sellerProducts.size})")
                        add("my_posts" to "Articles (${state.myPosts.size})")
                        add("orders" to "My Orders (${state.buyerOrders.size})")
                        add("profile" to "Profile")
                    }
                    else -> {
                        add("client_home" to "Client Hub")
                        add("orders" to "Orders & Licenses (${state.buyerOrders.size})")
                        add("my_posts" to "My Drafts (${state.myPosts.size})")
                        add("profile" to "Profile")
                    }
                }
            }
            Row(
                modifier = Modifier.horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                sections.forEach { (key, label) ->
                    FilterChip(
                        selected = section == key,
                        onClick = { section = key },
                        label = { Text(label, fontSize = 12.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                            labelColor = p.textSecondary,
                        ),
                        border = FilterChipDefaults.filterChipBorder(
                            enabled = true,
                            selected = section == key,
                            borderColor = p.borderHairline,
                            selectedBorderColor = p.accentBorder,
                        ),
                    )
                }
            }
        }

        // ============================================================
        // 1. CUSTOMER / CLIENT ROLE HOME
        // ============================================================
        if (section == "client_home" && user.isClient) {
            item {
                val pm = state.personalMetrics
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        MetricTile(
                            label = "Active Licenses",
                            value = "${pm?.activeLicenses ?: 0}",
                            hint = "Ready to download",
                            highlight = true,
                            modifier = Modifier.weight(1f),
                        )
                        MetricTile(
                            label = "My Orders",
                            value = "${pm?.buyerOrders ?: state.buyerOrders.size}",
                            hint = "Invoices & receipts",
                            modifier = Modifier.weight(1f),
                        )
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        MetricTile(
                            label = "My Drafts",
                            value = "${pm?.totalPosts ?: state.myPosts.size}",
                            hint = "${pm?.draftPosts ?: 0} drafts",
                            modifier = Modifier.weight(1f),
                        )
                        MetricTile(
                            label = "Connected Devices",
                            value = "${state.myDevices.size}",
                            hint = "Hardware vault",
                            modifier = Modifier.weight(1f),
                        )
                    }
                }
            }
            item {
                DevFolioCard {
                    Text("CLIENT QUICK ACTIONS", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                    Spacer(Modifier.height(10.dp))
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(
                            onClick = { vm.selectTab(AppTab.Marketplace) },
                            modifier = Modifier.weight(1f),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Icon(Icons.Rounded.ShoppingBag, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Browse Store", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                        OutlinedButton(
                            onClick = { vm.selectTab(AppTab.AiBrain) },
                            modifier = Modifier.weight(1f),
                            border = BorderStroke(1.dp, p.borderStrong),
                        ) {
                            Icon(Icons.Rounded.Psychology, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.textPrimary)
                            Spacer(Modifier.width(6.dp))
                            Text("AI Consultant", fontSize = 12.sp, color = p.textPrimary)
                        }
                    }
                    Spacer(Modifier.height(8.dp))
                    OutlinedButton(
                        onClick = { section = "orders" },
                        modifier = Modifier.fillMaxWidth(),
                        border = BorderStroke(1.dp, p.accentBorder),
                    ) {
                        Icon(Icons.Rounded.Key, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.accentInk)
                        Spacer(Modifier.width(6.dp))
                        Text("View My Orders & License Keys", fontSize = 12.sp, color = p.accentInk, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }

        // ============================================================
        // 2. SELLER ROLE STUDIO (KPIs + PACKAGE MANAGER)
        // ============================================================
        if (section == "seller_overview" && user.isSeller) {
            item {
                val sm = state.sellerMetrics
                if (sm == null && state.adminLoading) {
                    LoadingBlock("Loading Seller Studio metrics...")
                } else {
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile(
                                label = "Net Payout",
                                value = sm?.formattedNet ?: "$0.00",
                                hint = "After platform fee",
                                highlight = true,
                                modifier = Modifier.weight(1f),
                            )
                            MetricTile(
                                label = "Gross Sales",
                                value = sm?.formattedGross ?: "$0.00",
                                hint = "${sm?.totalSales ?: 0} paid sales",
                                modifier = Modifier.weight(1f),
                            )
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile(
                                label = "Published Pkgs",
                                value = "${sm?.publishedProducts ?: 0}/${sm?.totalProducts ?: 0}",
                                hint = "Live on marketplace",
                                modifier = Modifier.weight(1f),
                            )
                            MetricTile(
                                label = "Pending Review",
                                value = "${sm?.pendingReviewProducts ?: 0}",
                                hint = "Admin approval queue",
                                modifier = Modifier.weight(1f),
                            )
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile(
                                label = "Platform Fee",
                                value = sm?.formattedCommission ?: "$0.00",
                                hint = "Commission share",
                                modifier = Modifier.weight(1f),
                            )
                            MetricTile(
                                label = "Published Posts",
                                value = "${state.personalMetrics?.publishedPosts ?: 0}",
                                hint = "${state.personalMetrics?.totalViews ?: 0} total views",
                                modifier = Modifier.weight(1f),
                            )
                        }
                        Spacer(Modifier.height(4.dp))
                        Button(
                            onClick = { showCreatePackageSheet = true },
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Icon(Icons.Rounded.AddBusiness, contentDescription = null, modifier = Modifier.size(18.dp))
                            Spacer(Modifier.width(8.dp))
                            Text("Publish New Marketplace Package", fontWeight = FontWeight.Bold)
                        }
                        OutlinedButton(
                            onClick = { showCreatePostSheet = true },
                            modifier = Modifier.fillMaxWidth(),
                            border = BorderStroke(1.dp, p.borderStrong),
                        ) {
                            Icon(Icons.Rounded.EditNote, contentDescription = null, modifier = Modifier.size(18.dp), tint = p.textPrimary)
                            Spacer(Modifier.width(8.dp))
                            Text("Write & Publish Engineering Article", color = p.textPrimary, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
        }

        if (section == "seller_packages" && user.isSeller) {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("MY SELLER PACKAGES", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Button(
                        onClick = { showCreatePackageSheet = true },
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) {
                        Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("New Package", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
            if (state.sellerProducts.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No packages published yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Spacer(Modifier.height(4.dp))
                        Text(
                            "Create your first Laravel package, kit, or template and submit it for Admin approval.",
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                        )
                    }
                }
            } else {
                items(state.sellerProducts, key = { "spkg_${it.id}" }) { pkg ->
                    SellerPackageCard(
                        pkg = pkg,
                        isAdminQueue = false,
                        onDelete = { deletePackageTarget = pkg },
                    )
                }
            }
        }

        // ============================================================
        // 3. ADMIN COMMAND CENTER SECTIONS
        // ============================================================
        if (section == "admin_overview" && user.isAdmin) {
            item {
                val m = state.workspaceMetrics
                if (m == null) {
                    LoadingBlock("Loading admin telemetry...")
                } else {
                    val admins = m.usersByRole["admin"] ?: 0
                    val sellers = m.usersByRole["seller"] ?: 0
                    val clients = m.usersByRole["user"] ?: 0
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile("Paid Revenue", m.formattedRevenue, "${m.paidOrders}/${m.totalOrders} orders", highlight = true, modifier = Modifier.weight(1f))
                            MetricTile("Client CSAT", "${String.format("%.1f", m.averageCustomerRating)} ★", "${m.approvedCustomerReviews} live · ${m.pendingCustomerReviews} pending", modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile("Users by Role", "${m.totalUsers}", "$admins Admin · $sellers Seller · $clients Client", modifier = Modifier.weight(1f))
                            MetricTile("Pkg Queue", "${state.adminReviewQueueProducts.size}", "${m.totalProducts} total pkgs", modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile("Live Handoffs", "${m.activeHandoffs}", "AI & Telegram", modifier = Modifier.weight(1f))
                            MetricTile("Gateways", "${m.enabledGateways}/${m.totalGateways}", "Stripe · Binance · Crypto", modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            MetricTile("Hire Inquiries", "${m.unreadInquiries}", "Unread CRM", modifier = Modifier.weight(1f))
                            MetricTile("Articles", "${m.publishedPosts}", "Published blog", modifier = Modifier.weight(1f))
                        }
                        Button(
                            onClick = { vm.adminTrainBrainNow() },
                            enabled = !state.busyAction,
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Icon(Icons.Rounded.Psychology, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Train Self-Learning AI Brain Now", fontWeight = FontWeight.Bold)
                        }
                    }
                }
            }
        }

        // ADMIN SELLER PACKAGE REVIEW QUEUE
        if (section == "admin_pkg_queue" && user.isAdmin) {
            item {
                Text("PENDING SELLER SUBMISSIONS (${state.adminReviewQueueProducts.size})", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
            }
            if (state.adminReviewQueueProducts.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("Review queue is clear", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Text("All seller-submitted packages have been reviewed.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            } else {
                items(state.adminReviewQueueProducts, key = { "qpkg_${it.id}" }) { pkg ->
                    SellerPackageCard(
                        pkg = pkg,
                        isAdminQueue = true,
                        onApprove = { vm.adminReviewPackage(pkg.id, "approve") },
                        onReject = { rejectPackageTarget = pkg },
                        onArchive = { vm.adminReviewPackage(pkg.id, "archive") },
                    )
                }
            }

            if (state.sellerProducts.isNotEmpty()) {
                item {
                    Spacer(Modifier.height(6.dp))
                    Text("ALL PLATFORM PACKAGES (${state.sellerProducts.size})", style = MaterialTheme.typography.labelMedium, color = p.textMuted)
                }
                items(state.sellerProducts.take(12), key = { "allpkg_${it.id}" }) { pkg ->
                    SellerPackageCard(
                        pkg = pkg,
                        isAdminQueue = true,
                        onApprove = if (pkg.status != "published") ({ vm.adminReviewPackage(pkg.id, "approve") }) else null,
                        onReject = if (pkg.status == "submitted") ({ rejectPackageTarget = pkg }) else null,
                        onArchive = if (pkg.status != "archived") ({ vm.adminReviewPackage(pkg.id, "archive") }) else null,
                    )
                }
            }
        }

        // ADMIN USERS & ROLE GOVERNANCE (Admin / Seller / Client)
        if (section == "admin_users" && user.isAdmin) {
            items(state.adminUsers, key = { "adm_u_${it.id}" }) { u ->
                val isSelf = u.id == user.id
                val isPeerAdmin = u.role == "admin"
                DevFolioCard(accentBorder = isPeerAdmin) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(u.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text(u.email, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            val roleLabel = when (u.role) {
                                "admin" -> "Admin"
                                "seller" -> "Seller"
                                else -> "Client"
                            }
                            StatusPill(
                                roleLabel,
                                when (u.role) {
                                    "admin" -> PillTone.Accent
                                    "seller" -> PillTone.Amber
                                    else -> PillTone.Neutral
                                },
                            )
                            if (u.suspended) StatusPill("Suspended", PillTone.Danger)
                        }
                    }
                    Spacer(Modifier.height(6.dp))
                    Text(
                        text = "${u.productsCount} pkgs · ${u.ordersCount} orders · ${u.postsCount} posts",
                        style = MaterialTheme.typography.labelSmall,
                        color = p.textSecondary,
                    )
                    if (!isSelf && !isPeerAdmin) {
                        Spacer(Modifier.height(10.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            val targetRole = if (u.role == "seller") "user" else "seller"
                            val toggleLabel = if (u.role == "seller") "Set as Client" else "Promote to Seller"
                            FilledTonalButton(
                                onClick = { vm.adminUpdateUserRole(u.id, targetRole) },
                                colors = ButtonDefaults.filledTonalButtonColors(
                                    containerColor = p.accentSoft,
                                    contentColor = p.accentInk,
                                ),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                            ) {
                                Text(toggleLabel, fontSize = 11.sp, fontWeight = FontWeight.SemiBold)
                            }
                            OutlinedButton(
                                onClick = { vm.adminToggleSuspendUser(u.id) },
                                border = BorderStroke(1.dp, if (u.suspended) p.accentBorder else p.danger.copy(alpha = 0.45f)),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                            ) {
                                Text(
                                    if (u.suspended) "Reactivate" else "Suspend",
                                    fontSize = 11.sp,
                                    color = if (u.suspended) p.accentInk else p.dangerInk,
                                )
                            }
                        }
                    }
                }
            }
        }

        // ADMIN REVIEWS & SIGNED INVITE GENERATOR
        if (section == "admin_reviews" && user.isAdmin) {
            item {
                DevFolioCard(accentBorder = true) {
                    Text("CREATE SIGNED CLIENT REVIEW INVITE", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(value = invName, onValueChange = { invName = it }, label = { Text("Client Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = invEmail, onValueChange = { invEmail = it }, label = { Text("Client Email *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(value = invCompany, onValueChange = { invCompany = it }, label = { Text("Company") }, singleLine = true, modifier = Modifier.weight(1f))
                        OutlinedTextField(value = invProject, onValueChange = { invProject = it }, label = { Text("Project") }, singleLine = true, modifier = Modifier.weight(1f))
                    }
                    Spacer(Modifier.height(10.dp))
                    Button(
                        onClick = {
                            vm.adminCreateInvite(invName, invEmail, invCompany, invProject) { created ->
                                invName = ""; invEmail = ""; invCompany = ""; invProject = ""
                                sharePlainText(
                                    context,
                                    "Client Review Invitation",
                                    "Hi ${created.clientName}, please share your honest satisfaction rating via your verified client link: ${created.inviteUrl}",
                                )
                            }
                        },
                        enabled = !state.busyAction && invName.length >= 2 && invEmail.contains("@"),
                        modifier = Modifier.fillMaxWidth(),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Icon(Icons.Rounded.Share, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Generate & Share Invite Link", fontWeight = FontWeight.Bold)
                    }
                }
            }

            items(state.adminReviews, key = { "adm_rev_${it.id}" }) { item ->
                DevFolioCard {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        StarRatingRow(item.rating.toDouble())
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            StatusPill(
                                item.status,
                                when (item.status) {
                                    "approved" -> PillTone.Accent
                                    "pending" -> PillTone.Amber
                                    else -> PillTone.Neutral
                                },
                            )
                            if (item.isFeatured) StatusPill("Featured", PillTone.Accent)
                        }
                    }
                    Spacer(Modifier.height(6.dp))
                    Text("“${item.headline}”", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                    Text(item.body, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    Spacer(Modifier.height(6.dp))
                    Text("${item.reviewerName} · ${item.reviewerCompany ?: item.source}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    Spacer(Modifier.height(10.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        if (item.status != "approved") {
                            Button(
                                onClick = { vm.adminModerateReview(item.id, "approved", true, item.isFeatured, item.adminReply.orEmpty()) },
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) { Text("Approve", fontSize = 12.sp) }
                        }
                        OutlinedButton(onClick = { moderateTarget = item }) {
                            Text("Reply / Edit", fontSize = 12.sp, color = p.textPrimary)
                        }
                    }
                }
            }
        }

        // ADMIN HIRE & CONSULTING INQUIRIES
        if (section == "admin_inquiries" && user.isAdmin) {
            if (state.adminInquiries.isEmpty()) {
                item { DevFolioCard { Text("No inquiries received yet.", color = p.textSecondary) } }
            } else {
                items(state.adminInquiries, key = { "adm_inq_${it.id}" }) { inq ->
                    DevFolioCard(accentBorder = inq.status == "new") {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text(inq.subject, style = MaterialTheme.typography.titleMedium, color = p.textPrimary, modifier = Modifier.weight(1f))
                            StatusPill(
                                inq.statusLabel,
                                when (inq.status) {
                                    "new" -> PillTone.Amber
                                    "replied" -> PillTone.Accent
                                    else -> PillTone.Neutral
                                },
                            )
                        }
                        Spacer(Modifier.height(4.dp))
                        Text(
                            "${inq.name} (${inq.email})${inq.company?.let { " · $it" } ?: ""}",
                            style = MaterialTheme.typography.labelSmall,
                            color = p.textMuted,
                        )
                        Spacer(Modifier.height(6.dp))
                        Text(inq.message, style = MaterialTheme.typography.bodySmall, color = p.textSecondary, maxLines = 4)
                        Spacer(Modifier.height(10.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            if (inq.status != "replied") {
                                Button(
                                    onClick = { vm.adminUpdateInquiryStatus(inq.id, "replied") },
                                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                                ) { Text("Mark Replied", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                            }
                            if (inq.status != "archived") {
                                OutlinedButton(
                                    onClick = { vm.adminUpdateInquiryStatus(inq.id, "archived") },
                                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                                ) { Text("Archive", fontSize = 11.sp, color = p.textPrimary) }
                            }
                        }
                    }
                }
            }
        }

        // ADMIN LIVE AI & TELEGRAM INBOX
        if (section == "admin_inbox" && user.isAdmin) {
            if (state.adminConversations.isEmpty()) {
                item { DevFolioCard { Text("No active AI/Telegram conversations yet.", color = p.textSecondary) } }
            } else {
                items(state.adminConversations.take(12), key = { "conv_${it.publicId}" }) { conv ->
                    val draft = replyDrafts[conv.publicId].orEmpty()
                    DevFolioCard {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text("${conv.visitorName ?: "Visitor"} (${conv.shortRef})", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            StatusPill(
                                conv.status,
                                if (conv.status == "human_handoff") PillTone.Amber else PillTone.Neutral,
                            )
                        }
                        Spacer(Modifier.height(6.dp))
                        conv.messages.takeLast(2).forEach { m ->
                            val who = m.senderName?.takeIf { it.isNotBlank() } ?: when {
                                m.isVisitor -> "VISITOR"
                                m.isHumanAdmin -> "SHAMIM"
                                m.isSystem -> "SYSTEM"
                                else -> "AI BRAIN"
                            }
                            Text(
                                "$who: ${m.body}",
                                style = MaterialTheme.typography.bodySmall,
                                color = p.textSecondary,
                                maxLines = 3,
                            )
                        }
                        Spacer(Modifier.height(8.dp))
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            OutlinedTextField(
                                value = draft,
                                onValueChange = { replyDrafts[conv.publicId] = it },
                                placeholder = { Text("Reply live to visitor & Telegram...", fontSize = 12.sp) },
                                singleLine = true,
                                modifier = Modifier.weight(1f),
                            )
                            FilledIconButton(
                                onClick = {
                                    vm.adminReplyConversation(conv.publicId, draft)
                                    replyDrafts[conv.publicId] = ""
                                },
                                enabled = draft.isNotBlank(),
                                colors = IconButtonDefaults.filledIconButtonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) {
                                Icon(Icons.AutoMirrored.Rounded.Send, contentDescription = "Send Reply")
                            }
                        }
                    }
                }
            }
        }

        // ADMIN 7 PAYMENT GATEWAYS MONITOR (INCLUDING BINANCE PAY & CRYPTO)
        if (section == "admin_payments" && user.isAdmin) {
            items(state.adminGateways, key = { "adm_gw_${it.driver}" }) { gw ->
                DevFolioCard(accentBorder = gw.driver == "binance" || gw.driver == "crypto") {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(gw.displayName, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text(
                                "${gw.driver.uppercase()} · ${gw.supportedCurrencies.joinToString(", ")}",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                        }
                        StatusPill(
                            if (gw.isEnabled && gw.isReady) "Live Ready" else "Disabled",
                            if (gw.isEnabled && gw.isReady) PillTone.Accent else PillTone.Neutral,
                        )
                    }
                    gw.description?.let {
                        Spacer(Modifier.height(6.dp))
                        Text(it, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                    if (gw.readinessErrors.isNotEmpty()) {
                        Spacer(Modifier.height(6.dp))
                        Text("Needs setup: ${gw.readinessErrors.first()}", style = MaterialTheme.typography.labelSmall, color = p.amberInk)
                    }
                }
            }
        }

        // ADMIN ALL PLATFORM ORDERS
        if (section == "admin_orders" && user.isAdmin) {
            if (state.adminOrders.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No platform orders recorded yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Text("Customer purchases across all 7 payment gateways appear here.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            } else {
                items(state.adminOrders, key = { "adm_ord_${it.id}" }) { ord ->
                    DevFolioCard {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text(ord.orderNumber, fontFamily = FontFamily.Monospace, fontWeight = FontWeight.Bold, color = p.textPrimary)
                            StatusPill(ord.statusLabel, if (ord.isPaid) PillTone.Accent else PillTone.Amber)
                        }
                        Text("${ord.invoiceNumber} · ${ord.formattedTotal}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        if (ord.status == "processing") {
                            Spacer(Modifier.height(8.dp))
                            Button(
                                onClick = { vm.adminVerifyManualPayment(ord.orderNumber) },
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) {
                                Text("Verify Manual Payment & Issue License", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                            }
                        }
                    }
                }
            }
        }

        // ============================================================
        // 4. SHARED: MY ORDERS & LICENSES (CLIENT & SELLER)
        // ============================================================
        if (section == "orders") {
            if (state.buyerOrders.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No orders yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Spacer(Modifier.height(4.dp))
                        Text("Packages you claim or purchase appear here with instant license keys and invoices.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                        Spacer(Modifier.height(10.dp))
                        Button(
                            onClick = { vm.selectTab(AppTab.Marketplace) },
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Text("Explore Marketplace", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
            } else {
                items(state.buyerOrders, key = { "ord_${it.id}" }) { ord ->
                    DevFolioCard {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text(ord.orderNumber, fontFamily = FontFamily.Monospace, fontWeight = FontWeight.Bold, color = p.textPrimary)
                            StatusPill(ord.statusLabel, if (ord.isPaid) PillTone.Accent else PillTone.Amber)
                        }
                        Text("${ord.invoiceNumber} · ${ord.formattedTotal}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        Spacer(Modifier.height(8.dp))
                        ord.entitlements.forEach { ent ->
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(ent.productName, style = MaterialTheme.typography.bodySmall, color = p.textPrimary)
                                    Text(ent.licenseKey, style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                                }
                                TextButton(onClick = {
                                    copyTextToClipboard(context, "License Key", ent.licenseKey)
                                    vm.showToast("License key copied!")
                                }) {
                                    Text("Copy Key", fontSize = 11.sp)
                                }
                            }
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            if (ord.isPayable) {
                                Button(
                                    onClick = { vm.openOrderCheckout(ord.orderNumber) },
                                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                ) { Text("Pay Now", fontSize = 12.sp, fontWeight = FontWeight.Bold) }
                                OutlinedButton(onClick = { vm.cancelBuyerOrder(ord.orderNumber) }) {
                                    Text("Cancel", fontSize = 12.sp, color = p.dangerInk)
                                }
                            }
                            if (ord.isPaid) {
                                FilledTonalButton(
                                    onClick = { reviewOrderTarget = ord },
                                    colors = ButtonDefaults.filledTonalButtonColors(
                                        containerColor = p.accentSoft,
                                        contentColor = p.accentInk,
                                    ),
                                ) { Text("Rate Purchase", fontSize = 12.sp) }
                            }
                            if (ord.invoiceUrl.isNotBlank()) {
                                OutlinedButton(onClick = { openSecureCustomTab(context, ord.invoiceUrl) }) {
                                    Text("Invoice", fontSize = 12.sp, color = p.textPrimary)
                                }
                            }
                        }
                    }
                }
            }
        }

        // ============================================================
        // 5. SHARED: MY WRITING / ARTICLES (CLIENT DRAFTS & SELLER PUBLISH)
        // ============================================================
        if (section == "my_posts") {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text(
                        if (user.isSeller) "SELLER ARTICLES & CHANGELOGS" else "MY WRITING & DRAFTS",
                        style = MaterialTheme.typography.labelMedium,
                        color = p.accentInk,
                    )
                    Button(
                        onClick = { showCreatePostSheet = true },
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) {
                        Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text(if (user.isSeller) "Write Article" else "New Draft", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
            if (state.myPosts.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No articles yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Text(
                            if (user.isSeller) "Publish release notes and technical guides to promote your marketplace packages."
                            else "Draft technical notes or articles directly from your Client Hub.",
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                        )
                    }
                }
            } else {
                items(state.myPosts, key = { "mypost_${it.id}" }) { post ->
                    DevFolioCard {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Text(post.title, style = MaterialTheme.typography.titleMedium, color = p.textPrimary, modifier = Modifier.weight(1f))
                            StatusPill(post.statusLabel, if (post.status == "published") PillTone.Accent else PillTone.Neutral)
                        }
                        Spacer(Modifier.height(4.dp))
                        Text("${post.readingTime} min read · ${post.viewCount} views", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        if (post.status != "published" && user.hasPermission("post:publish")) {
                            Spacer(Modifier.height(8.dp))
                            Button(
                                onClick = { vm.publishUserPost(post.id) },
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                            ) {
                                Text("Publish Live", fontSize = 11.sp, fontWeight = FontWeight.Bold)
                            }
                        }
                    }
                }
            }
        }

        // ============================================================
        // 6. SHARED: PROFILE & CONNECTED MOBILE DEVICES
        // ============================================================
        if (section == "profile") {
            item {
                DevFolioCard {
                    Text("ACCOUNT PROFILE", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(value = profileName, onValueChange = { profileName = it }, label = { Text("Display Name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(value = profileEmail, onValueChange = { profileEmail = it }, label = { Text("Email Address") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(10.dp))
                    Button(
                        onClick = { vm.updateAccountProfile(profileName, profileEmail) },
                        enabled = !state.busyAction && profileName.length >= 2 && profileEmail.contains("@"),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Text("Save Profile", fontWeight = FontWeight.Bold)
                    }
                }
            }
            item {
                DevFolioCard {
                    Text("REGISTERED MOBILE DEVICES (${state.myDevices.size})", style = MaterialTheme.typography.labelMedium, color = p.textMuted)
                    Spacer(Modifier.height(8.dp))
                    if (state.myDevices.isEmpty()) {
                        Text("Current Android device authenticated via Sanctum hardware vault.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    } else {
                        state.myDevices.forEach { dev ->
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Column {
                                    Text(dev.deviceName.ifBlank { "Android Device" }, style = MaterialTheme.typography.bodySmall, color = p.textPrimary)
                                    Text("${dev.platform.uppercase()} · v${dev.appVersion}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                                }
                                StatusPill("Active", PillTone.Accent)
                            }
                        }
                    }
                }
            }
        }

        item { Spacer(Modifier.height(24.dp)) }
    }

    // ---- Modals & Bottom Sheets ----

    state.activeOrderDetail?.let { orderDetail ->
        CheckoutOrderSheet(
            detail = orderDetail,
            busy = state.busyAction,
            onDismiss = { vm.closeOrderCheckout() },
            onPay = { driver, phone, manualRef, manualSender, cryptoCoin ->
                vm.payOrder(orderDetail.order.orderNumber, driver, phone, manualRef, manualSender, cryptoCoin)
            },
        )
    }

    reviewOrderTarget?.let { ord ->
        WriteReviewBottomSheet(
            defaultName = user.name,
            defaultEmail = user.email,
            busy = state.busyAction,
            onDismiss = { reviewOrderTarget = null },
            onSubmit = { name, email, role, company, cat, proj, rating, headline, body, rec ->
                vm.submitReview(
                    reviewerName = name,
                    reviewerEmail = email,
                    reviewerRole = role,
                    reviewerCompany = company,
                    serviceCategory = "marketplace_package",
                    projectTitle = ord.items.firstOrNull()?.productName ?: proj,
                    rating = rating,
                    headline = headline,
                    body = body,
                    wouldRecommend = rec,
                    orderNumber = ord.orderNumber,
                    productId = ord.items.firstOrNull()?.productId,
                    onSuccess = { reviewOrderTarget = null },
                )
            },
        )
    }

    moderateTarget?.let { target ->
        AdminModerateReviewSheet(
            review = target,
            onDismiss = { moderateTarget = null },
            onSave = { st, ver, feat, rep ->
                vm.adminModerateReview(target.id, st, ver, feat, rep)
                moderateTarget = null
            },
        )
    }

    if (showCreatePackageSheet) {
        SellerCreatePackageSheet(
            categories = state.sellerCategories,
            busy = state.busyAction,
            onDismiss = { showCreatePackageSheet = false },
            onCreate = { name, tagline, desc, pricing, priceUsd, license, version, catId, status ->
                vm.createSellerPackage(name, tagline, desc, pricing, priceUsd, license, version, catId, status) {
                    showCreatePackageSheet = false
                }
            },
        )
    }

    if (showCreatePostSheet) {
        CreatePostSheet(
            canPublish = user.hasPermission("post:publish"),
            busy = state.busyAction,
            onDismiss = { showCreatePostSheet = false },
            onSave = { title, excerpt, body, publishNow ->
                vm.createUserPost(title, excerpt, body, publishNow) { showCreatePostSheet = false }
            },
        )
    }

    deletePackageTarget?.let { pkg ->
        AlertDialog(
            onDismissRequest = { deletePackageTarget = null },
            containerColor = p.surface,
            title = { Text("Delete Package?", color = p.textPrimary) },
            text = { Text("Remove “${pkg.name}” from your Seller Studio? Existing buyer licenses remain preserved.", color = p.textSecondary) },
            confirmButton = {
                Button(
                    onClick = {
                        vm.deleteSellerPackage(pkg.id)
                        deletePackageTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = p.danger, contentColor = p.accentFg),
                ) { Text("Delete") }
            },
            dismissButton = {
                TextButton(onClick = { deletePackageTarget = null }) { Text("Cancel") }
            },
        )
    }

    rejectPackageTarget?.let { pkg ->
        var notes by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { rejectPackageTarget = null },
            containerColor = p.surface,
            title = { Text("Request Revisions", color = p.textPrimary) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("Return “${pkg.name}” to seller draft with review feedback:", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    OutlinedTextField(value = notes, onValueChange = { notes = it }, label = { Text("Review Notes") }, minLines = 2, modifier = Modifier.fillMaxWidth())
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        vm.adminReviewPackage(pkg.id, "reject", notes)
                        rejectPackageTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = p.amber, contentColor = p.accentFg),
                ) { Text("Return to Draft") }
            },
            dismissButton = {
                TextButton(onClick = { rejectPackageTarget = null }) { Text("Cancel") }
            },
        )
    }
}

@Composable
private fun SellerPackageCard(
    pkg: SellerProductDto,
    isAdminQueue: Boolean,
    onApprove: (() -> Unit)? = null,
    onReject: (() -> Unit)? = null,
    onArchive: (() -> Unit)? = null,
    onDelete: (() -> Unit)? = null,
) {
    val p = LocalDevFolioPalette.current
    val tone = when (pkg.status) {
        "published" -> PillTone.Accent
        "submitted" -> PillTone.Amber
        else -> PillTone.Neutral
    }
    DevFolioCard(accentBorder = pkg.status == "submitted") {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Column(modifier = Modifier.weight(1f)) {
                Text(pkg.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                Text(
                    "v${pkg.version} · ${pkg.formattedPrice} · ${pkg.licenseLabel}",
                    style = MaterialTheme.typography.labelSmall,
                    color = p.textMuted,
                )
            }
            StatusPill(pkg.statusLabel, tone)
        }
        Spacer(Modifier.height(6.dp))
        Text(pkg.tagline, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
        Spacer(Modifier.height(6.dp))
        Text(
            text = "${pkg.salesCount} sales · ${pkg.downloadsCount} downloads${pkg.seller?.name?.let { " · by $it" } ?: ""}",
            style = MaterialTheme.typography.labelSmall,
            color = p.textMuted,
        )
        pkg.reviewNotes?.takeIf { it.isNotBlank() }?.let { note ->
            Spacer(Modifier.height(6.dp))
            Text("Reviewer Note: $note", style = MaterialTheme.typography.labelSmall, color = p.amberInk)
        }
        Spacer(Modifier.height(10.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            if (isAdminQueue) {
                onApprove?.let {
                    Button(
                        onClick = it,
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) { Text("Approve", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                }
                onReject?.let {
                    OutlinedButton(onClick = it, contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp)) {
                        Text("Request Edit", fontSize = 11.sp, color = p.amberInk)
                    }
                }
                onArchive?.let {
                    OutlinedButton(onClick = it, contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp)) {
                        Text("Archive", fontSize = 11.sp, color = p.textSecondary)
                    }
                }
            } else {
                onDelete?.let {
                    OutlinedButton(
                        onClick = it,
                        border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) { Text("Delete", fontSize = 11.sp, color = p.dangerInk) }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun SellerCreatePackageSheet(
    categories: List<ProductCategoryDto>,
    busy: Boolean,
    onDismiss: () -> Unit,
    onCreate: (String, String, String, String, Double, String, String, Int?, String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var name by remember { mutableStateOf("") }
    var tagline by remember { mutableStateOf("") }
    var description by remember { mutableStateOf("") }
    var pricingModel by remember { mutableStateOf("one_time") }
    var priceUsdText by remember { mutableStateOf("49") }
    var licenseType by remember { mutableStateOf("commercial") }
    var version by remember { mutableStateOf("1.0.0") }
    var selectedCatId by remember(categories) { mutableStateOf(categories.firstOrNull()?.id) }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        LazyColumn(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp),
            contentPadding = PaddingValues(bottom = 32.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item {
                Text("SELLER STUDIO · NEW PACKAGE", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                Text("Publish to Marketplace", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            }
            item {
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Package Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(6.dp))
                OutlinedTextField(value = tagline, onValueChange = { tagline = it }, label = { Text("Short Tagline *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(6.dp))
                OutlinedTextField(value = description, onValueChange = { description = it }, label = { Text("Technical Description (Markdown) *") }, minLines = 3, modifier = Modifier.fillMaxWidth())
            }
            item {
                Text("PRICING & LICENSE", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                Spacer(Modifier.height(4.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    listOf("one_time" to "Commercial Paid", "free" to "Free ($0)").forEach { (key, label) ->
                        FilterChip(
                            selected = pricingModel == key,
                            onClick = { pricingModel = key },
                            label = { Text(label, fontSize = 12.sp) },
                            colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                        )
                    }
                }
                Spacer(Modifier.height(6.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (pricingModel == "one_time") {
                        OutlinedTextField(value = priceUsdText, onValueChange = { priceUsdText = it }, label = { Text("Price (USD)") }, singleLine = true, modifier = Modifier.weight(1f))
                    }
                    OutlinedTextField(value = version, onValueChange = { version = it }, label = { Text("Version") }, singleLine = true, modifier = Modifier.weight(1f))
                }
                Spacer(Modifier.height(6.dp))
                Row(modifier = Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    listOf("commercial" to "Commercial", "extended" to "Extended", "personal" to "Personal", "mit" to "MIT").forEach { (key, label) ->
                        FilterChip(
                            selected = licenseType == key,
                            onClick = { licenseType = key },
                            label = { Text(label, fontSize = 11.sp) },
                            colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                        )
                    }
                }
            }
            if (categories.isNotEmpty()) {
                item {
                    Text("CATEGORY", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    Spacer(Modifier.height(4.dp))
                    Row(modifier = Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        categories.forEach { cat ->
                            FilterChip(
                                selected = selectedCatId == cat.id,
                                onClick = { selectedCatId = cat.id },
                                label = { Text(cat.name, fontSize = 11.sp) },
                                colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                            )
                        }
                    }
                }
            }
            item {
                val valid = !busy && name.trim().length >= 3 && tagline.trim().length >= 6 && description.trim().length >= 10
                val parsedPrice = priceUsdText.trim().toDoubleOrNull() ?: 0.0
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        onClick = { onCreate(name, tagline, description, pricingModel, parsedPrice, licenseType, version, selectedCatId, "draft") },
                        enabled = valid,
                        modifier = Modifier.weight(1f),
                    ) { Text("Save Draft", color = p.textPrimary) }
                    Button(
                        onClick = { onCreate(name, tagline, description, pricingModel, parsedPrice, licenseType, version, selectedCatId, "submitted") },
                        enabled = valid,
                        modifier = Modifier.weight(1f),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) { Text(if (busy) "Submitting..." else "Submit for Review", fontWeight = FontWeight.Bold) }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun CreatePostSheet(
    canPublish: Boolean,
    busy: Boolean,
    onDismiss: () -> Unit,
    onSave: (String, String, String, Boolean) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var title by remember { mutableStateOf("") }
    var excerpt by remember { mutableStateOf("") }
    var body by remember { mutableStateOf("") }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 32.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text(if (canPublish) "WRITE & PUBLISH ARTICLE" else "NEW CLIENT DRAFT", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            OutlinedTextField(value = title, onValueChange = { title = it }, label = { Text("Article Title *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = excerpt, onValueChange = { excerpt = it }, label = { Text("Summary Excerpt") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = body, onValueChange = { body = it }, label = { Text("Markdown Content *") }, minLines = 4, modifier = Modifier.fillMaxWidth())
            val valid = !busy && title.trim().length >= 3 && body.trim().length >= 10
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedButton(
                    onClick = { onSave(title, excerpt, body, false) },
                    enabled = valid,
                    modifier = Modifier.weight(1f),
                ) { Text("Save Draft", color = p.textPrimary) }
                if (canPublish) {
                    Button(
                        onClick = { onSave(title, excerpt, body, true) },
                        enabled = valid,
                        modifier = Modifier.weight(1f),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) { Text("Publish Live", fontWeight = FontWeight.Bold) }
                }
            }
        }
    }
}

@Composable
private fun AuthCardScreen(state: DevFolioUiState, vm: AppViewModel) {
    val p = LocalDevFolioPalette.current
    var isRegister by remember { mutableStateOf(false) }
    var accountType by remember { mutableStateOf("user") }
    var name by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var serverUrlDraft by remember(state.apiBaseUrl) { mutableStateOf(state.apiBaseUrl) }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        item {
            DevFolioCard(accentBorder = true) {
                Text("SANCTUM ZERO-TRUST RBAC AUTH", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                Text(
                    if (isRegister) "Create Your Account" else "Sign In to Workspace",
                    style = MaterialTheme.typography.headlineMedium,
                    color = p.textPrimary,
                )
                Spacer(Modifier.height(6.dp))
                Text(
                    "Role-adaptive workspace for Admin, Seller, and Customer / Client accounts backed by hardware-encrypted Sanctum tokens.",
                    style = MaterialTheme.typography.bodySmall,
                    color = p.textSecondary,
                )
                Spacer(Modifier.height(12.dp))

                state.authError?.let {
                    ErrorBanner(it)
                    Spacer(Modifier.height(10.dp))
                }

                if (isRegister) {
                    Text("CHOOSE ACCOUNT ROLE", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    Spacer(Modifier.height(6.dp))
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        listOf(
                            Triple("user", "Customer / Client", "Orders, Licenses & Reviews"),
                            Triple("seller", "Seller Studio", "Publish & Sell Packages"),
                        ).forEach { (key, title, subtitle) ->
                            val selected = accountType == key
                            Surface(
                                onClick = { accountType = key },
                                modifier = Modifier.weight(1f),
                                shape = RoundedCornerShape(12.dp),
                                color = if (selected) p.accentSoft else p.subtle,
                                border = BorderStroke(1.dp, if (selected) p.accentBorder else p.borderHairline),
                            ) {
                                Column(modifier = Modifier.padding(10.dp)) {
                                    Text(
                                        title,
                                        style = MaterialTheme.typography.labelMedium,
                                        color = if (selected) p.accentInk else p.textPrimary,
                                    )
                                    Text(subtitle, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                                }
                            }
                        }
                    }
                    Spacer(Modifier.height(10.dp))
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Full Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(8.dp))
                } else if (BuildConfig.DEBUG) {
                    Text("QUICK ROLE LOGIN (LOCAL QA)", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    Spacer(Modifier.height(4.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        listOf(
                            Triple("Admin", "test@example.com", "password"),
                            Triple("Seller", "seller@example.com", "password"),
                            Triple("Client", "user@example.com", "password"),
                        ).forEach { (label, demoEmail, demoPass) ->
                            AssistChip(
                                onClick = {
                                    email = demoEmail
                                    password = demoPass
                                },
                                label = { Text(label, fontSize = 11.sp) },
                            )
                        }
                    }
                    Spacer(Modifier.height(8.dp))
                }

                OutlinedTextField(value = email, onValueChange = { email = it }, label = { Text("Email Address *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(8.dp))
                OutlinedTextField(
                    value = password,
                    onValueChange = { password = it },
                    label = { Text("Password *") },
                    visualTransformation = PasswordVisualTransformation(),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                Spacer(Modifier.height(14.dp))
                Button(
                    onClick = {
                        if (isRegister) vm.registerAccount(name, email, password, accountType)
                        else vm.signIn(email, password)
                    },
                    enabled = !state.authBusy && email.contains("@") && password.length >= 6 && (!isRegister || name.length >= 2),
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    Text(
                        if (state.authBusy) "Authenticating..."
                        else if (isRegister) (if (accountType == "seller") "Create Seller Account" else "Create Client Account")
                        else "Sign In",
                        fontWeight = FontWeight.Bold,
                    )
                }
                Spacer(Modifier.height(6.dp))
                TextButton(onClick = { isRegister = !isRegister }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                    Text(
                        if (isRegister) "Already have an account? Sign In" else "New here? Register as Client or Seller",
                        color = p.accentInk,
                    )
                }
            }
        }

        // Developer Server Endpoint Config Card
        item {
            DevFolioCard {
                Text("API SERVER ENDPOINT", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                Spacer(Modifier.height(6.dp))
                OutlinedTextField(
                    value = serverUrlDraft,
                    onValueChange = { serverUrlDraft = it },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth(),
                )
                Spacer(Modifier.height(8.dp))
                if (BuildConfig.DEBUG) {
                    Row(
                        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                    ) {
                        val presets = buildList {
                            add("USB (127.0.0.1)" to "http://127.0.0.1:8000/api/v1")
                            add("Emulator (10.0.2.2)" to "http://10.0.2.2:8000/api/v1")
                            if (BuildConfig.LAN_API_BASE_URL.isNotBlank()) {
                                add("Wi-Fi LAN" to BuildConfig.LAN_API_BASE_URL)
                            }
                        }
                        presets.forEach { (label, url) ->
                            AssistChip(
                                onClick = {
                                    serverUrlDraft = url
                                    vm.updateApiBaseUrl(url)
                                },
                                label = { Text(label, fontSize = 11.sp) },
                            )
                        }
                    }
                    Spacer(Modifier.height(8.dp))
                }
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                    OutlinedButton(onClick = { vm.updateApiBaseUrl(serverUrlDraft) }) {
                        Text("Save & Reconnect", fontSize = 12.sp, color = p.textPrimary)
                    }
                    StatusPill("v${state.serverVersion}", PillTone.Neutral)
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AdminModerateReviewSheet(
    review: AdminCustomerReviewDto,
    onDismiss: () -> Unit,
    onSave: (status: String, verified: Boolean, featured: Boolean, reply: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var status by remember { mutableStateOf(review.status) }
    var verified by remember { mutableStateOf(review.isVerified) }
    var featured by remember { mutableStateOf(review.isFeatured) }
    var reply by remember { mutableStateOf(review.adminReply.orEmpty()) }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text("Moderate & Reply as Founder", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            Text("“${review.headline}” — ${review.reviewerName}", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("approved", "pending", "hidden", "rejected").forEach { st ->
                    FilterChip(selected = status == st, onClick = { status = st }, label = { Text(st, fontSize = 11.sp) })
                }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Checkbox(checked = verified, onCheckedChange = { verified = it })
                    Text("Verified", style = MaterialTheme.typography.bodySmall, color = p.textPrimary)
                }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Checkbox(checked = featured, onCheckedChange = { featured = it })
                    Text("Featured", style = MaterialTheme.typography.bodySmall, color = p.textPrimary)
                }
            }
            OutlinedTextField(
                value = reply,
                onValueChange = { reply = it },
                label = { Text("Public Founder Reply") },
                minLines = 3,
                modifier = Modifier.fillMaxWidth(),
            )
            Button(
                onClick = { onSave(status, verified, featured, reply) },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) {
                Text("Save Moderation & Publish", fontWeight = FontWeight.Bold)
            }
        }
    }
}
