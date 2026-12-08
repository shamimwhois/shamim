package com.shamimstack.devfolio.ui.screens

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Comment
import androidx.compose.material.icons.automirrored.rounded.MenuOpen
import androidx.compose.material.icons.automirrored.rounded.ReceiptLong
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.automirrored.rounded.TrendingUp
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.AdminCustomerReviewDto
import com.shamimstack.devfolio.core.model.AdminGatewayDto
import com.shamimstack.devfolio.core.model.AdminUserDto
import com.shamimstack.devfolio.core.model.AiConversationDto
import com.shamimstack.devfolio.core.model.DashboardPostDto
import com.shamimstack.devfolio.core.model.OrderDto
import com.shamimstack.devfolio.core.model.PostCategoryDto
import com.shamimstack.devfolio.core.model.ProductCategoryDto
import com.shamimstack.devfolio.core.model.SellerProductDto
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppTab
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

private data class SectionHeaderMeta(
    val title: String,
    val subtitle: String,
    val icon: ImageVector,
)

private fun sectionMetaFor(section: String): SectionHeaderMeta = when (section) {
    "overview_personal" -> SectionHeaderMeta("Overview", "Licenses, orders & connected devices", Icons.Rounded.Dashboard)
    "overview_creator" -> SectionHeaderMeta("Overview", "Earnings, storefront & published articles", Icons.Rounded.Dashboard)
    "overview_mgmt" -> SectionHeaderMeta("Admin Overview", "Revenue, articles, ratings & live platform", Icons.Rounded.Dashboard)
    "my_posts" -> SectionHeaderMeta("Blog & Articles", "Write, edit, publish & manage posts", Icons.Rounded.EditNote)
    "taxonomy" -> SectionHeaderMeta("Blog Groups & Tags", "Create blog groups, tags & store categories", Icons.Rounded.Category)
    "comments" -> SectionHeaderMeta("Comment Moderation", "Approve, reject or remove reader comments", Icons.AutoMirrored.Rounded.Comment)
    "pkg_queue" -> SectionHeaderMeta("Packages & Store", "Create, review & publish store packages", Icons.Rounded.Inventory2)
    "my_packages" -> SectionHeaderMeta("My Packages", "Create, submit & manage listings", Icons.Rounded.Inventory2)
    "members" -> SectionHeaderMeta("Users & Accounts", "Create accounts, assign roles & suspend", Icons.Rounded.Group)
    "rbac" -> SectionHeaderMeta("Roles & Permissions", "Dynamic access rules for User, Seller & Admin", Icons.Rounded.AdminPanelSettings)
    "portfolio_cms" -> SectionHeaderMeta("Portfolio CMS", "Manage public profile, projects & highlights", Icons.Rounded.Tune)
    "ai_brain_admin" -> SectionHeaderMeta("AI Brain & Telegram", "Knowledge base entries, training & bot tools", Icons.Rounded.Psychology)
    "settings" -> SectionHeaderMeta("Site Settings & Audit", "Announcement banner, cache, diagnostics & logs", Icons.Rounded.Settings)
    "reviews" -> SectionHeaderMeta("Reviews & Invites", "Moderate feedback & create invite links", Icons.Rounded.StarRate)
    "inquiries" -> SectionHeaderMeta("Inquiries & Hiring", "Client project & hiring role leads", Icons.Rounded.MailOutline)
    "inbox" -> SectionHeaderMeta("Live Support Desk", "Real-time AI & Telegram conversations", Icons.Rounded.Forum)
    "gateways" -> SectionHeaderMeta("Payment Gateways", "Toggle live/sandbox & checkout channels", Icons.Rounded.AccountBalanceWallet)
    "all_orders" -> SectionHeaderMeta("All Orders", "Verify transfers, refund & manage invoices", Icons.AutoMirrored.Rounded.ReceiptLong)
    "orders" -> SectionHeaderMeta("Orders & Licenses", "Invoices, license keys & purchase reviews", Icons.AutoMirrored.Rounded.ReceiptLong)
    "profile" -> SectionHeaderMeta("Profile & Security", "Account details, password, tokens & devices", Icons.Rounded.ManageAccounts)
    else -> SectionHeaderMeta("Account", "Manage your workspace", Icons.Rounded.AccountCircle)
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WorkspaceScreen(
    state: DevFolioUiState,
    vm: AppViewModel,
    activeSection: String = vm.resolvedWorkspaceSection(),
    onOpenSidebar: () -> Unit = {},
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current
    val user = state.user

    if (user == null) {
        AuthCardScreen(state = state, vm = vm)
        return
    }

    val section = activeSection.ifBlank { vm.defaultSectionFor(user) }
    val headerMeta = remember(section) { sectionMetaFor(section) }

    // Modal sheet & sub-tab states
    var reviewOrderTarget by remember { mutableStateOf<OrderDto?>(null) }
    var moderateTarget by remember { mutableStateOf<AdminCustomerReviewDto?>(null) }
    var showCreatePackageSheet by remember { mutableStateOf(false) }
    var showCreatePostSheet by remember { mutableStateOf(false) }
    var deletePostTarget by remember { mutableStateOf<DashboardPostDto?>(null) }
    var editGroupTarget by remember { mutableStateOf<PostCategoryDto?>(null) }
    var deletePackageTarget by remember { mutableStateOf<SellerProductDto?>(null) }
    var rejectPackageTarget by remember { mutableStateOf<SellerProductDto?>(null) }
    var showCreateUserSheet by remember { mutableStateOf(false) }
    var deleteUserTarget by remember { mutableStateOf<AdminUserDto?>(null) }
    var editGatewayTarget by remember { mutableStateOf<AdminGatewayDto?>(null) }
    var showAddProjectSheet by remember { mutableStateOf(false) }
    var showAddHighlightSheet by remember { mutableStateOf(false) }
    var showAddBrainEntrySheet by remember { mutableStateOf(false) }

    var postSearchQuery by remember { mutableStateOf("") }
    var activeTaxTab by remember { mutableStateOf("groups") }
    var activeCmsTab by remember { mutableStateOf("profile") }
    var selectedRbacRole by remember { mutableStateOf("user") }
    var activeSettingsTab by remember { mutableStateOf(if (user.canManageSettings) "brand" else "audit") }

    // Invite form state
    var invName by remember { mutableStateOf("") }
    var invEmail by remember { mutableStateOf("") }
    var invCompany by remember { mutableStateOf("") }
    var invProject by remember { mutableStateOf("") }

    // Profile form state
    var profileName by remember(user.name) { mutableStateOf(user.name) }
    var profileEmail by remember(user.email) { mutableStateOf(user.email) }
    var profileCurrentPassword by remember { mutableStateOf("") }

    val replyDrafts = remember { mutableStateMapOf<String, String>() }
    val workspaceListState = rememberLazyListState()

    LaunchedEffect(section) {
        workspaceListState.scrollToItem(0)
    }

    LazyColumn(
        state = workspaceListState,
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        // Sleek Section Banner + 1-Tap Sidebar Menu Trigger
        item {
            DevFolioCard(accentBorder = true, accentWash = true) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Box(
                        modifier = Modifier
                            .size(44.dp)
                            .clip(RoundedCornerShape(13.dp))
                            .background(p.accentSoft)
                            .border(1.dp, p.accentBorder, RoundedCornerShape(13.dp)),
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            imageVector = headerMeta.icon,
                            contentDescription = null,
                            tint = p.accentInk,
                            modifier = Modifier.size(22.dp),
                        )
                    }
                    Column(modifier = Modifier.weight(1f)) {
                        Text(
                            text = headerMeta.title,
                            style = MaterialTheme.typography.titleLarge,
                            color = p.textPrimary,
                            maxLines = 1,
                        )
                        Spacer(Modifier.height(2.dp))
                        Text(
                            text = headerMeta.subtitle,
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                            maxLines = 1,
                        )
                    }
                    FilledTonalButton(
                        onClick = onOpenSidebar,
                        shape = RoundedCornerShape(11.dp),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 8.dp),
                        colors = ButtonDefaults.filledTonalButtonColors(
                            containerColor = p.subtle,
                            contentColor = p.textPrimary,
                        ),
                    ) {
                        Icon(Icons.AutoMirrored.Rounded.MenuOpen, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.accentInk)
                        Spacer(Modifier.width(5.dp))
                        Text("Menu", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }

        // ============================================================
        // 1. PERSONAL OVERVIEW
        // ============================================================
        if (section == "overview_personal" && user.isClient) {
            item {
                val pm = state.personalMetrics
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        MetricTile(
                            label = "Licenses",
                            value = "${pm?.activeLicenses ?: 0}",
                            hint = "Active downloads",
                            highlight = true,
                            icon = Icons.Rounded.Key,
                            modifier = Modifier.weight(1f),
                        )
                        MetricTile(
                            label = "Orders",
                            value = "${pm?.buyerOrders ?: state.buyerOrders.size}",
                            hint = "Invoices & receipts",
                            icon = Icons.AutoMirrored.Rounded.ReceiptLong,
                            modifier = Modifier.weight(1f),
                        )
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        MetricTile(
                            label = "Drafts",
                            value = "${pm?.totalPosts ?: state.myPosts.size}",
                            hint = "${pm?.draftPosts ?: 0} saved",
                            icon = Icons.Rounded.EditNote,
                            modifier = Modifier.weight(1f),
                        )
                        MetricTile(
                            label = "Devices",
                            value = "${state.myDevices.size}",
                            hint = "Signed in",
                            icon = Icons.Rounded.Smartphone,
                            modifier = Modifier.weight(1f),
                        )
                    }
                }
            }
            item {
                DevFolioCard {
                    Text("QUICK ACTIONS", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                    Spacer(Modifier.height(10.dp))
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(
                            onClick = { vm.selectTab(AppTab.Marketplace) },
                            modifier = Modifier.weight(1f).height(44.dp),
                            shape = RoundedCornerShape(12.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Icon(Icons.Rounded.ShoppingBag, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(6.dp))
                            Text("Browse Store", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                        OutlinedButton(
                            onClick = { vm.selectTab(AppTab.AiBrain) },
                            modifier = Modifier.weight(1f).height(44.dp),
                            shape = RoundedCornerShape(12.dp),
                            border = BorderStroke(1.dp, p.borderStrong),
                        ) {
                            Icon(Icons.Rounded.AutoAwesome, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.textPrimary)
                            Spacer(Modifier.width(6.dp))
                            Text("AI Chat", fontSize = 12.sp, color = p.textPrimary)
                        }
                    }
                    Spacer(Modifier.height(8.dp))
                    OutlinedButton(
                        onClick = { vm.openWorkspaceSection("orders") },
                        modifier = Modifier.fillMaxWidth().height(44.dp),
                        shape = RoundedCornerShape(12.dp),
                        border = BorderStroke(1.dp, p.accentBorder),
                    ) {
                        Icon(Icons.Rounded.Key, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.accentInk)
                        Spacer(Modifier.width(6.dp))
                        Text("View Orders & License Keys", fontSize = 12.sp, color = p.accentInk, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }

        // ============================================================
        // 2. CREATOR / PUBLISHING OVERVIEW & PACKAGES
        // ============================================================
        if (section == "overview_creator" && user.isSeller) {
            item {
                val sm = state.sellerMetrics
                if (sm == null && state.adminLoading) {
                    LoadingBlock("Loading overview...")
                } else {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile(
                                label = "Net Earnings",
                                value = sm?.formattedNet ?: "$0.00",
                                hint = "After platform fee",
                                highlight = true,
                                icon = Icons.Rounded.AccountBalanceWallet,
                                modifier = Modifier.weight(1f),
                            )
                            MetricTile(
                                label = "Gross Sales",
                                value = sm?.formattedGross ?: "$0.00",
                                hint = "${sm?.totalSales ?: 0} paid orders",
                                icon = Icons.AutoMirrored.Rounded.TrendingUp,
                                modifier = Modifier.weight(1f),
                            )
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile(
                                label = "Published",
                                value = "${sm?.publishedProducts ?: 0}/${sm?.totalProducts ?: 0}",
                                hint = "Live on Store",
                                icon = Icons.Rounded.Inventory2,
                                modifier = Modifier.weight(1f),
                            )
                            MetricTile(
                                label = "In Review",
                                value = "${sm?.pendingReviewProducts ?: 0}",
                                hint = "Pending approval",
                                icon = Icons.Rounded.PendingActions,
                                modifier = Modifier.weight(1f),
                            )
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile(
                                label = "Platform Fee",
                                value = sm?.formattedCommission ?: "$0.00",
                                hint = "Commission share",
                                modifier = Modifier.weight(1f),
                            )
                            MetricTile(
                                label = "Articles",
                                value = "${state.personalMetrics?.publishedPosts ?: 0}",
                                hint = "${state.personalMetrics?.totalViews ?: 0} views",
                                icon = Icons.Rounded.EditNote,
                                modifier = Modifier.weight(1f),
                            )
                        }
                        Spacer(Modifier.height(2.dp))
                        Button(
                            onClick = { showCreatePackageSheet = true },
                            modifier = Modifier.fillMaxWidth().height(46.dp),
                            shape = RoundedCornerShape(12.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(18.dp))
                            Spacer(Modifier.width(8.dp))
                            Text("Publish New Package", fontWeight = FontWeight.Bold)
                        }
                        OutlinedButton(
                            onClick = { showCreatePostSheet = true },
                            modifier = Modifier.fillMaxWidth().height(46.dp),
                            shape = RoundedCornerShape(12.dp),
                            border = BorderStroke(1.dp, p.borderStrong),
                        ) {
                            Icon(Icons.Rounded.EditNote, contentDescription = null, modifier = Modifier.size(18.dp), tint = p.textPrimary)
                            Spacer(Modifier.width(8.dp))
                            Text("Write New Article", color = p.textPrimary, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
        }

        if (section == "my_packages" && user.isSeller) {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("LISTINGS (${state.sellerProducts.size})", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Button(
                        onClick = { showCreatePackageSheet = true },
                        shape = RoundedCornerShape(11.dp),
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
                        Text("No packages yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Spacer(Modifier.height(4.dp))
                        Text(
                            "Create your first Laravel package, kit, or starter template and submit it for review.",
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                        )
                    }
                }
            } else {
                items(state.sellerProducts, key = { "spkg_${it.id}" }) { pkg ->
                    PackageListingCard(
                        pkg = pkg,
                        isReviewQueue = false,
                        onDelete = { deletePackageTarget = pkg },
                    )
                }
            }
        }

        // ============================================================
        // 3. PLATFORM MANAGEMENT OVERVIEW & TOOLS
        // ============================================================
        if (section == "overview_mgmt" && user.isAdmin) {
            item {
                val m = state.workspaceMetrics
                if (m == null) {
                    LoadingBlock("Loading overview...")
                } else {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile("Revenue", m.formattedRevenue, "${m.paidOrders}/${m.totalOrders} orders", highlight = true, icon = Icons.Rounded.Payments, modifier = Modifier.weight(1f))
                            MetricTile("Rating", "${String.format("%.1f", m.averageCustomerRating)} ★", "${m.approvedCustomerReviews} live · ${m.pendingCustomerReviews} pending", icon = Icons.Rounded.StarRate, modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile("Members", "${m.totalUsers}", "Registered accounts", icon = Icons.Rounded.Group, modifier = Modifier.weight(1f))
                            MetricTile("Queue", "${state.adminReviewQueueProducts.size}", "${m.totalProducts} packages", icon = Icons.Rounded.Inventory2, modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile("Live Support", "${m.activeHandoffs}", "Active threads", icon = Icons.Rounded.Forum, modifier = Modifier.weight(1f))
                            MetricTile("Gateways", "${m.enabledGateways}/${m.totalGateways}", "Payment channels", icon = Icons.Rounded.AccountBalanceWallet, modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            MetricTile("Inquiries", "${m.unreadInquiries}", "Unread messages", icon = Icons.Rounded.MailOutline, modifier = Modifier.weight(1f))
                            MetricTile("Articles", "${m.publishedPosts}", "Published posts", icon = Icons.Rounded.EditNote, modifier = Modifier.weight(1f))
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(
                                onClick = { showCreatePostSheet = true },
                                modifier = Modifier.weight(1f).height(46.dp),
                                shape = RoundedCornerShape(12.dp),
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) {
                                Icon(Icons.Rounded.EditNote, contentDescription = null, modifier = Modifier.size(16.dp))
                                Spacer(Modifier.width(5.dp))
                                Text("Write Article", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                            }
                            FilledTonalButton(
                                onClick = { vm.openWorkspaceSection("taxonomy") },
                                modifier = Modifier.weight(1f).height(46.dp),
                                shape = RoundedCornerShape(12.dp),
                                colors = ButtonDefaults.filledTonalButtonColors(containerColor = p.accentSoft, contentColor = p.accentInk),
                            ) {
                                Icon(Icons.Rounded.Category, contentDescription = null, modifier = Modifier.size(16.dp))
                                Spacer(Modifier.width(5.dp))
                                Text("Blog Groups", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                            }
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedButton(
                                onClick = { vm.openWorkspaceSection("inbox") },
                                modifier = Modifier.weight(1f).height(44.dp),
                                shape = RoundedCornerShape(12.dp),
                            ) {
                                Icon(Icons.Rounded.Forum, contentDescription = null, modifier = Modifier.size(15.dp), tint = p.textPrimary)
                                Spacer(Modifier.width(5.dp))
                                Text("Live Support", fontSize = 12.sp, color = p.textPrimary)
                            }
                            OutlinedButton(
                                onClick = { vm.openWorkspaceSection("portfolio_cms") },
                                modifier = Modifier.weight(1f).height(44.dp),
                                shape = RoundedCornerShape(12.dp),
                            ) {
                                Icon(Icons.Rounded.Tune, contentDescription = null, modifier = Modifier.size(15.dp), tint = p.textPrimary)
                                Spacer(Modifier.width(5.dp))
                                Text("Portfolio CMS", fontSize = 12.sp, color = p.textPrimary)
                            }
                        }
                        OutlinedButton(
                            onClick = { vm.adminTrainBrainNow() },
                            enabled = !state.busyAction,
                            modifier = Modifier.fillMaxWidth().height(44.dp),
                            shape = RoundedCornerShape(12.dp),
                            border = BorderStroke(1.dp, p.accentBorder),
                        ) {
                            Icon(Icons.Rounded.AutoAwesome, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.accentInk)
                            Spacer(Modifier.width(6.dp))
                            Text("Sync AI Knowledge Base", fontWeight = FontWeight.SemiBold, color = p.accentInk)
                        }
                    }
                }
            }
        }

        // PACKAGE STUDIO & REVIEW QUEUE
        if (section == "pkg_queue" && user.canManageAnyProduct) {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("PENDING SUBMISSIONS (${state.adminReviewQueueProducts.size})", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    if (user.canCreateProduct) {
                        Button(
                            onClick = { showCreatePackageSheet = true },
                            shape = RoundedCornerShape(11.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                        ) {
                            Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                            Spacer(Modifier.width(4.dp))
                            Text("New Package", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
            }
            if (state.adminReviewQueueProducts.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("Queue is clear", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Text("All submitted packages have been reviewed.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            } else {
                items(state.adminReviewQueueProducts, key = { "qpkg_${it.id}" }) { pkg ->
                    PackageListingCard(
                        pkg = pkg,
                        isReviewQueue = true,
                        onApprove = { vm.adminReviewPackage(pkg.id, "approve") },
                        onReject = { rejectPackageTarget = pkg },
                        onArchive = { vm.adminReviewPackage(pkg.id, "archive") },
                    )
                }
            }

            if (state.sellerProducts.isNotEmpty()) {
                item {
                    Spacer(Modifier.height(6.dp))
                    Text("ALL PACKAGES (${state.sellerProducts.size})", style = MaterialTheme.typography.labelMedium, color = p.textMuted)
                }
                items(state.sellerProducts.take(20), key = { "allpkg_${it.id}" }) { pkg ->
                    PackageListingCard(
                        pkg = pkg,
                        isReviewQueue = true,
                        onApprove = if (pkg.status != "published") ({ vm.adminReviewPackage(pkg.id, "approve") }) else null,
                        onReject = if (pkg.status == "submitted") ({ rejectPackageTarget = pkg }) else null,
                        onArchive = if (pkg.status != "archived") ({ vm.adminReviewPackage(pkg.id, "archive") }) else null,
                        onDelete = { deletePackageTarget = pkg },
                    )
                }
            }
        }

        // MEMBERS & USERS DIRECTORY
        if (section == "members" && user.canManageUsers) {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("ACCOUNTS (${state.adminUsers.size})", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Button(
                        onClick = { showCreateUserSheet = true },
                        shape = RoundedCornerShape(11.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) {
                        Icon(Icons.Rounded.PersonAdd, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Create User", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }
            items(state.adminUsers, key = { "adm_u_${it.id}" }) { u ->
                val isSelf = u.id == user.id
                val isOwner = u.role == "admin"
                DevFolioCard(accentBorder = isOwner) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(u.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text(u.email, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                        if (u.suspended) {
                            StatusPill("Suspended", PillTone.Danger)
                        } else if (isOwner) {
                            StatusPill("Admin", PillTone.Accent)
                        } else if (u.role == "seller") {
                            StatusPill("Seller", PillTone.Amber)
                        } else {
                            StatusPill("User", PillTone.Neutral)
                        }
                    }
                    Spacer(Modifier.height(6.dp))
                    Text(
                        text = "${u.productsCount} packages · ${u.ordersCount} orders · ${u.postsCount} articles",
                        style = MaterialTheme.typography.labelSmall,
                        color = p.textSecondary,
                    )
                    if (!isSelf && !isOwner) {
                        Spacer(Modifier.height(10.dp))
                        Row(
                            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            if (user.canManageRoles) {
                                val targetRole = if (u.role == "seller") "user" else "seller"
                                val toggleLabel = if (u.role == "seller") "Set User" else "Promote Seller"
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
                            }
                            OutlinedButton(
                                onClick = { vm.adminToggleSuspendUser(u.id) },
                                border = BorderStroke(1.dp, if (u.suspended) p.accentBorder else p.amber.copy(alpha = 0.55f)),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                            ) {
                                Text(
                                    if (u.suspended) "Reactivate" else "Suspend",
                                    fontSize = 11.sp,
                                    color = if (u.suspended) p.accentInk else p.amberInk,
                                )
                            }
                            OutlinedButton(
                                onClick = { deleteUserTarget = u },
                                border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                            ) {
                                Text("Delete", fontSize = 11.sp, color = p.dangerInk)
                            }
                        }
                    }
                }
            }
        }

        // REVIEWS & INVITE LINKS
        if (section == "reviews" && user.isAdmin) {
            item {
                DevFolioCard(accentBorder = true) {
                    Text("INVITE CLIENT FEEDBACK", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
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
                                    "Hi ${created.clientName}, please share your feedback via your verified review link: ${created.inviteUrl}",
                                )
                            }
                        },
                        enabled = !state.busyAction && invName.length >= 2 && invEmail.contains("@"),
                        modifier = Modifier.fillMaxWidth(),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Icon(Icons.Rounded.Share, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Create & Share Link", fontWeight = FontWeight.Bold)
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
                        OutlinedButton(
                            onClick = { vm.adminDeleteReview(item.id) },
                            border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                        ) { Text("Delete", fontSize = 12.sp, color = p.dangerInk) }
                    }
                }
            }
        }

        // INQUIRIES
        if (section == "inquiries" && user.isAdmin) {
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
                        if (!inq.hiringRoleLabel.isNullOrBlank() || !inq.engagementModelLabel.isNullOrBlank()) {
                            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                inq.hiringRoleLabel?.takeIf { it.isNotBlank() }?.let { StatusPill(it, PillTone.Accent) }
                                inq.engagementModelLabel?.takeIf { it.isNotBlank() }?.let { StatusPill(it, PillTone.Neutral) }
                            }
                            Spacer(Modifier.height(4.dp))
                        }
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
                            OutlinedButton(
                                onClick = { vm.adminDeleteInquiry(inq.id) },
                                border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                            ) { Text("Delete", fontSize = 11.sp, color = p.dangerInk) }
                        }
                    }
                }
            }
        }

        // LIVE SUPPORT INBOX (Full Native Admin Live Support Desk)
        if (section == "inbox" && user.isAdmin) {
            item {
                val liveHandoffCount = state.adminConversations.count { it.status == "human_handoff" }
                val onlineCount = state.adminConversations.count { it.visitorIsOnline }
                DevFolioCard(accentBorder = liveHandoffCount > 0, accentWash = liveHandoffCount > 0) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.SpaceBetween,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                "ADMIN LIVE SUPPORT DESK",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.accentInk,
                            )
                            Text(
                                "Real-Time Customer Support",
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.Bold,
                                color = p.textPrimary,
                            )
                            Text(
                                "$liveHandoffCount live handoff · $onlineCount online now · Auto-syncs every 4s",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                        }
                        IconButton(onClick = { vm.refreshAdminConversations() }) {
                            Icon(Icons.Rounded.Refresh, contentDescription = "Sync inbox", tint = p.accent)
                        }
                    }
                    Spacer(Modifier.height(10.dp))
                    val filters = listOf(
                        "all" to "All (${state.adminConversations.size})",
                        "human_handoff" to "Live Handoff ($liveHandoffCount)",
                        "online" to "Online ($onlineCount)",
                        "ai_active" to "AI Active",
                        "resolved" to "Resolved",
                    )
                    Row(
                        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                    ) {
                        filters.forEach { (key, label) ->
                            val selected = state.adminSupportFilter == key
                            FilterChip(
                                selected = selected,
                                onClick = { vm.setAdminSupportFilter(key) },
                                label = { Text(label, fontSize = 11.sp) },
                                colors = FilterChipDefaults.filterChipColors(
                                    selectedContainerColor = p.accentSoft,
                                    selectedLabelColor = p.accentInk,
                                    labelColor = p.textSecondary,
                                ),
                                border = FilterChipDefaults.filterChipBorder(
                                    enabled = true,
                                    selected = selected,
                                    borderColor = p.borderHairline,
                                    selectedBorderColor = p.accentBorder,
                                ),
                            )
                        }
                    }
                }
            }

            val filteredConversations = state.adminConversations.filter { c ->
                when (state.adminSupportFilter) {
                    "human_handoff" -> c.status == "human_handoff"
                    "online" -> c.visitorIsOnline
                    "ai_active" -> c.status == "ai_active" || c.status == "awaiting_permission"
                    "resolved" -> c.status == "resolved" || c.status == "closed"
                    else -> true
                }
            }

            if (filteredConversations.isEmpty()) {
                item {
                    DevFolioCard {
                        Text(
                            "No conversations match this filter right now.",
                            color = p.textSecondary,
                            style = MaterialTheme.typography.bodySmall,
                        )
                    }
                }
            } else {
                items(filteredConversations, key = { "conv_${it.publicId}" }) { conv ->
                    val draft = replyDrafts[conv.publicId].orEmpty()
                    val lastMsg = conv.messages.lastOrNull()
                    DevFolioCard(accentBorder = conv.status == "human_handoff" || conv.visitorIsOnline) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    "${conv.visitorName ?: "Visitor"} · ${conv.shortRef}",
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.Bold,
                                    color = p.textPrimary,
                                )
                                if (!conv.visitorEmail.isNullOrBlank() || !conv.clientPhone.isNullOrBlank()) {
                                    Text(
                                        listOfNotNull(
                                            conv.visitorEmail?.takeIf { it.isNotBlank() },
                                            conv.clientPhone?.takeIf { it.isNotBlank() },
                                        ).joinToString(" · "),
                                        style = MaterialTheme.typography.labelSmall,
                                        color = p.textMuted,
                                    )
                                }
                            }
                            StatusPill(
                                text = when (conv.status) {
                                    "human_handoff" -> "Live Handoff"
                                    "resolved" -> "Resolved"
                                    else -> "AI Active"
                                },
                                tone = when (conv.status) {
                                    "human_handoff" -> PillTone.Amber
                                    "resolved" -> PillTone.Neutral
                                    else -> PillTone.Accent
                                },
                            )
                        }
                        Spacer(Modifier.height(6.dp))
                        Row(
                            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(6.dp),
                        ) {
                            if (conv.isAuthenticatedMember) {
                                StatusPill("Verified Member", PillTone.Accent)
                            }
                            StatusPill(
                                if (conv.visitorIsOnline) "● Online in Chat" else "Away",
                                if (conv.visitorIsOnline) PillTone.Accent else PillTone.Neutral,
                            )
                            conv.pricingEstimate?.formattedUsd?.takeIf { it.isNotBlank() }?.let { est ->
                                StatusPill(est, PillTone.Amber)
                            }
                            StatusPill("${conv.messagesCount} msgs", PillTone.Neutral)
                        }
                        if (lastMsg != null) {
                            Spacer(Modifier.height(8.dp))
                            Surface(
                                shape = RoundedCornerShape(10.dp),
                                color = p.subtle,
                                border = BorderStroke(1.dp, p.borderHairline),
                                modifier = Modifier.fillMaxWidth(),
                            ) {
                                val who = lastMsg.senderName?.takeIf { it.isNotBlank() } ?: when {
                                    lastMsg.isVisitor -> "Customer"
                                    lastMsg.isHumanAdmin -> "Shamim"
                                    lastMsg.isSystem -> "System"
                                    else -> "AI"
                                }
                                Text(
                                    "$who: ${lastMsg.body}",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = p.textSecondary,
                                    maxLines = 2,
                                    modifier = Modifier.padding(10.dp),
                                )
                            }
                        }
                        Spacer(Modifier.height(8.dp))
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Button(
                                onClick = { vm.openAdminConversation(conv.publicId) },
                                modifier = Modifier.weight(1f),
                                shape = RoundedCornerShape(10.dp),
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                contentPadding = PaddingValues(horizontal = 12.dp, vertical = 8.dp),
                            ) {
                                Icon(Icons.Rounded.Forum, contentDescription = null, modifier = Modifier.size(16.dp))
                                Spacer(Modifier.width(6.dp))
                                Text("Open Live Support Chat", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                            }
                            if (conv.status != "resolved") {
                                OutlinedButton(
                                    onClick = { vm.adminUpdateConversationStatus(conv.publicId, "resolved") },
                                    shape = RoundedCornerShape(10.dp),
                                    contentPadding = PaddingValues(horizontal = 10.dp, vertical = 8.dp),
                                ) {
                                    Text("Resolve", fontSize = 11.sp, color = p.textPrimary)
                                }
                            }
                        }
                        Spacer(Modifier.height(6.dp))
                        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            OutlinedTextField(
                                value = draft,
                                onValueChange = { replyDrafts[conv.publicId] = it },
                                placeholder = { Text("Quick live reply...", fontSize = 12.sp) },
                                singleLine = true,
                                modifier = Modifier.weight(1f),
                            )
                            FilledIconButton(
                                onClick = {
                                    vm.adminReplyConversation(conv.publicId, draft)
                                    replyDrafts[conv.publicId] = ""
                                },
                                enabled = draft.isNotBlank() && !state.adminReplying,
                                colors = IconButtonDefaults.filledIconButtonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) {
                                Icon(Icons.AutoMirrored.Rounded.Send, contentDescription = "Send Quick Reply")
                            }
                        }
                    }
                }
            }
        }

        // PAYMENT GATEWAYS
        if (section == "gateways" && user.canConfigurePayments) {
            items(state.adminGateways, key = { "adm_gw_${it.driver}" }) { gw ->
                DevFolioCard(accentBorder = gw.isEnabled && gw.isReady) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(gw.displayName, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text(
                                "${gw.driver.uppercase()} · ${gw.mode.uppercase()} · ${gw.supportedCurrencies.joinToString(", ")}",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                        }
                        StatusPill(
                            if (gw.isEnabled && gw.isReady) "Active" else "Inactive",
                            if (gw.isEnabled && gw.isReady) PillTone.Accent else PillTone.Neutral,
                        )
                    }
                    gw.description?.let {
                        Spacer(Modifier.height(6.dp))
                        Text(it, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                    if (gw.readinessErrors.isNotEmpty()) {
                        Spacer(Modifier.height(6.dp))
                        Text("Setup required: ${gw.readinessErrors.first()}", style = MaterialTheme.typography.labelSmall, color = p.amberInk)
                    }
                    Spacer(Modifier.height(8.dp))
                    FilledTonalButton(
                        onClick = { editGatewayTarget = gw },
                        colors = ButtonDefaults.filledTonalButtonColors(containerColor = p.accentSoft, contentColor = p.accentInk),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) { Text("Configure / Toggle", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) }
                }
            }
        }

        // ALL ORDERS
        if (section == "all_orders" && user.canViewAllSales) {
            if (state.adminOrders.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No orders yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Text("Completed and pending orders appear here.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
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
                        Spacer(Modifier.height(8.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            if (ord.status == "processing" && user.canManageOrders) {
                                Button(
                                    onClick = { vm.adminVerifyManualPayment(ord.orderNumber) },
                                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                                ) { Text("Verify Transfer", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                            }
                            if (ord.isPaid && user.canProcessRefunds) {
                                OutlinedButton(
                                    onClick = { vm.adminRefundOrder(ord.orderNumber) },
                                    border = BorderStroke(1.dp, p.amber.copy(alpha = 0.55f)),
                                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                                ) { Text("Refund", fontSize = 11.sp, color = p.amberInk) }
                            }
                            if (ord.status in setOf("pending", "processing", "failed") && user.canManageOrders) {
                                OutlinedButton(
                                    onClick = { vm.adminCancelOrder(ord.orderNumber) },
                                    border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                                ) { Text("Cancel", fontSize = 11.sp, color = p.dangerInk) }
                            }
                        }
                    }
                }
            }
        }

        // ============================================================
        // NEW FULL-ACCESS ADMIN & EDITORIAL SECTIONS
        // ============================================================
        if (section == "taxonomy" && user.canManageTaxonomy) {
            blogGroupsTaxonomySection(
                state = state,
                vm = vm,
                activeTaxTab = activeTaxTab,
                onSelectTaxTab = { activeTaxTab = it },
                onEditGroup = { editGroupTarget = it },
            )
        }

        if (section == "comments" && user.canModerateComments) {
            commentModerationSection(state = state, vm = vm)
        }

        if (section == "portfolio_cms" && user.canManageSettings) {
            portfolioCmsSection(
                state = state,
                vm = vm,
                activeCmsTab = activeCmsTab,
                onSelectCmsTab = { activeCmsTab = it },
                onOpenAddProject = { showAddProjectSheet = true },
                onOpenAddHighlight = { showAddHighlightSheet = true },
            )
        }

        if (section == "ai_brain_admin" && user.canManageSettings) {
            aiBrainAdminSection(
                state = state,
                vm = vm,
                onOpenAddEntry = { showAddBrainEntrySheet = true },
            )
        }

        if (section == "rbac" && user.canManageRoles) {
            rbacMatrixSection(
                state = state,
                vm = vm,
                selectedRole = selectedRbacRole,
                onSelectRole = { selectedRbacRole = it },
            )
        }

        if (section == "settings" && (user.canManageSettings || user.canViewAuditLogs)) {
            settingsAndAuditSection(
                state = state,
                vm = vm,
                user = user,
                activeSettingsTab = activeSettingsTab,
                onSelectSettingsTab = { activeSettingsTab = it },
            )
        }

        // ============================================================
        // 4. MY ORDERS & LICENSE KEYS
        // ============================================================
        if (section == "orders") {
            if (state.buyerOrders.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No orders yet", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        Spacer(Modifier.height(4.dp))
                        Text(
                            "Explore Store to claim free kits or purchase packages.",
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                        )
                        Spacer(Modifier.height(10.dp))
                        Button(
                            onClick = { vm.selectTab(AppTab.Marketplace) },
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Text("Explore Store", fontSize = 12.sp, fontWeight = FontWeight.Bold)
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
                                    vm.showToast("License key copied.")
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
                                ) { Text("Write Review", fontSize = 12.sp) }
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
        // 5. FULL EDITORIAL STUDIO: BLOG & ARTICLES (Admin, Seller, User)
        // ============================================================
        if (section == "my_posts" && user.canCreatePost) {
            editorialPostsSection(
                state = state,
                vm = vm,
                user = user,
                searchQuery = postSearchQuery,
                onSearchChange = { postSearchQuery = it },
                onOpenNewPost = { showCreatePostSheet = true },
                onDeleteRequest = { deletePostTarget = it },
            )
        }

        // ============================================================
        // 6. PROFILE & CONNECTED DEVICES
        // ============================================================
        if (section == "profile") {
            item {
                DevFolioCard {
                    Text("ACCOUNT DETAILS", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(10.dp))
                    OutlinedTextField(
                        value = profileName,
                        onValueChange = { profileName = it },
                        label = { Text("Full Name") },
                        leadingIcon = { Icon(Icons.Rounded.PersonOutline, contentDescription = null) },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    Spacer(Modifier.height(10.dp))
                    OutlinedTextField(
                        value = profileEmail,
                        onValueChange = { profileEmail = it },
                        label = { Text("Email Address") },
                        leadingIcon = { Icon(Icons.Rounded.MailOutline, contentDescription = null) },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    if (!profileEmail.trim().equals(user.email, ignoreCase = true)) {
                        Spacer(Modifier.height(10.dp))
                        OutlinedTextField(
                            value = profileCurrentPassword,
                            onValueChange = { profileCurrentPassword = it },
                            label = { Text("Current Password (to confirm email change)") },
                            visualTransformation = PasswordVisualTransformation(),
                            singleLine = true,
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.fillMaxWidth(),
                        )
                    }
                    Spacer(Modifier.height(12.dp))
                    Button(
                        onClick = {
                            vm.updateAccountProfile(profileName, profileEmail, profileCurrentPassword.ifBlank { null })
                            profileCurrentPassword = ""
                        },
                        enabled = !state.busyAction && profileName.length >= 2 && profileEmail.contains("@"),
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Text("Save Changes", fontWeight = FontWeight.Bold)
                    }
                }
            }
            accountSecurityExtraCards(state = state, vm = vm, context = context)
            item {
                DevFolioCard {
                    Text("CONNECTED DEVICES (${state.myDevices.size})", style = MaterialTheme.typography.labelMedium, color = p.textMuted)
                    Spacer(Modifier.height(10.dp))
                    if (state.myDevices.isEmpty()) {
                        Text("This device is currently signed in.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    } else {
                        state.myDevices.forEach { dev ->
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(vertical = 5.dp),
                                horizontalArrangement = Arrangement.spacedBy(10.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(36.dp)
                                        .clip(RoundedCornerShape(10.dp))
                                        .background(p.subtle)
                                        .border(1.dp, p.borderHairline, RoundedCornerShape(10.dp)),
                                    contentAlignment = Alignment.Center,
                                ) {
                                    Icon(Icons.Rounded.Smartphone, contentDescription = null, tint = p.accentInk, modifier = Modifier.size(18.dp))
                                }
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(dev.deviceName.ifBlank { "Android Device" }, style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.SemiBold, color = p.textPrimary)
                                    Text("${dev.platform.uppercase()} · v${dev.appVersion}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                                }
                                TextButton(onClick = { vm.unregisterDevice(dev.id) }) {
                                    Text("Remove", fontSize = 11.sp, color = p.dangerInk)
                                }
                            }
                        }
                    }
                }
            }
            item {
                DevFolioCard(accentBorder = state.apiConnected) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                "LIVE PLATFORM & API ENDPOINTS",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.accentInk,
                            )
                            Text(
                                "shamimstack.com · Real-Time Sync",
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.Bold,
                                color = p.textPrimary,
                            )
                        }
                        StatusPill(
                            text = if (state.apiConnected) {
                                state.apiLatencyMs?.let { "Online · ${it}ms" } ?: "Online"
                            } else {
                                "Offline"
                            },
                            tone = if (state.apiConnected) PillTone.Accent else PillTone.Amber,
                        )
                    }
                    Spacer(Modifier.height(10.dp))
                    val liveRows = listOf(
                        "Website" to state.canonicalSiteUrl,
                        "Active API Base" to state.apiBaseUrl,
                        "Health Check" to "${state.apiBaseUrl}/health",
                        "Auth & Login" to "${state.apiBaseUrl}/auth/login",
                        "Live AI & Support" to "${state.apiBaseUrl}/assistant/conversations",
                        "Push Notifications" to "${state.apiBaseUrl}/notifications",
                        "APK Release Feed" to "${state.apiBaseUrl}/mobile/release",
                        "App Links Verify" to "${state.canonicalSiteUrl}/.well-known/assetlinks.json",
                    )
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        liveRows.forEach { (label, url) ->
                            Column(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .clip(RoundedCornerShape(10.dp))
                                    .background(p.subtle)
                                    .border(1.dp, p.borderHairline, RoundedCornerShape(10.dp))
                                    .padding(horizontal = 10.dp, vertical = 7.dp),
                            ) {
                                Text(label, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                                Text(
                                    text = url,
                                    style = MaterialTheme.typography.labelSmall,
                                    fontFamily = FontFamily.Monospace,
                                    color = p.textPrimary,
                                )
                            }
                        }
                    }
                    if (state.phpVersion.isNotBlank() || state.laravelVersion.isNotBlank()) {
                        Spacer(Modifier.height(8.dp))
                        Text(
                            text = "Runtime: PHP ${state.phpVersion.ifBlank { "8.5" }} · Laravel ${state.laravelVersion.ifBlank { "13" }} · App v${state.serverVersion}",
                            style = MaterialTheme.typography.labelSmall,
                            fontFamily = FontFamily.Monospace,
                            color = p.textMuted,
                        )
                    }
                    Spacer(Modifier.height(10.dp))
                    Button(
                        onClick = { vm.pingHealth(showToastOnResult = true) },
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Icon(Icons.Rounded.Sync, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Ping Live Server", fontWeight = FontWeight.Bold, fontSize = 12.sp)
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
        CreatePackageSheet(
            categories = state.sellerCategories.ifEmpty { state.taxonomyProductCategories },
            canPublishDirectly = user.canReviewProducts,
            busy = state.busyAction,
            onDismiss = { showCreatePackageSheet = false },
            onCreate = { name, tagline, desc, pricing, priceUsd, license, version, catId, status ->
                vm.createSellerPackage(name, tagline, desc, pricing, priceUsd, license, version, catId, status) {
                    showCreatePackageSheet = false
                }
            },
        )
    }

    val activeSupportConv = state.activeAdminConversationPublicId?.let { id ->
        state.adminConversations.find { it.publicId == id }
    }
    if (activeSupportConv != null && user.isAdmin) {
        AdminLiveSupportChatSheet(
            conv = activeSupportConv,
            replying = state.adminReplying,
            onDismiss = { vm.closeAdminConversation() },
            onRefresh = { vm.refreshAdminConversations() },
            onSendReply = { text -> vm.adminReplyConversation(activeSupportConv.publicId, text) },
            onUpdateStatus = { status -> vm.adminUpdateConversationStatus(activeSupportConv.publicId, status) },
        )
    }

    if (showCreatePostSheet || state.editingPostDetail != null) {
        val editing = state.editingPostDetail
        PostEditorSheet(
            initialPost = editing,
            categories = state.taxonomyCategories,
            tags = state.taxonomyTags,
            canPublish = user.canPublishPost,
            canFeature = user.canFeaturePost,
            canManageTaxonomy = user.canManageTaxonomy,
            aiConfigured = state.editorAiConfigured,
            aiGenerating = state.editorAiGenerating,
            busy = state.busyAction,
            onCreateQuickGroup = { name, onCreated -> vm.createBlogGroup(name, "", onCreated) },
            onCreateQuickTag = { name, onCreated -> vm.createBlogTag(name, onCreated) },
            onGenerateAiDraft = { subject, onDraft -> vm.generateAiArticleDraft(subject, onDraft) },
            onDismiss = {
                showCreatePostSheet = false
                vm.closePostEditor()
            },
            onSave = { title, excerpt, body, categoryId, tagIds, isFeatured, publishNow ->
                if (editing != null && editing.id > 0) {
                    vm.updateUserPost(
                        id = editing.id,
                        title = title,
                        excerpt = excerpt,
                        body = body,
                        categoryId = categoryId,
                        tagIds = tagIds,
                        isFeatured = isFeatured,
                        status = if (publishNow && user.canPublishPost) "published" else "draft",
                    ) {
                        showCreatePostSheet = false
                    }
                } else {
                    vm.createUserPost(
                        title = title,
                        excerpt = excerpt,
                        body = body,
                        publishNow = publishNow,
                        categoryId = categoryId,
                        tagIds = tagIds,
                        isFeatured = isFeatured,
                    ) {
                        showCreatePostSheet = false
                    }
                }
            },
        )
    }

    editGroupTarget?.let { grp ->
        EditBlogGroupDialog(
            group = grp,
            busy = state.busyAction,
            onDismiss = { editGroupTarget = null },
            onSave = { name, desc ->
                vm.updateBlogGroup(grp.id, name, desc) { editGroupTarget = null }
            },
        )
    }

    deletePostTarget?.let { post ->
        AlertDialog(
            onDismissRequest = { deletePostTarget = null },
            containerColor = p.surface,
            title = { Text("Move Article to Trash?", color = p.textPrimary) },
            text = { Text("Move “${post.title}” to Trash? You can restore it anytime from the Trash filter.", color = p.textSecondary) },
            confirmButton = {
                Button(
                    onClick = {
                        vm.deleteUserPost(post.id)
                        deletePostTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = p.danger, contentColor = p.accentFg),
                ) { Text("Move to Trash") }
            },
            dismissButton = { TextButton(onClick = { deletePostTarget = null }) { Text("Cancel") } },
        )
    }

    if (showCreateUserSheet) {
        CreateAdminUserSheet(
            busy = state.busyAction,
            onDismiss = { showCreateUserSheet = false },
            onCreate = { name, email, pw, role ->
                vm.adminCreateUser(name, email, pw, role) { showCreateUserSheet = false }
            },
        )
    }

    deleteUserTarget?.let { u ->
        AlertDialog(
            onDismissRequest = { deleteUserTarget = null },
            containerColor = p.surface,
            title = { Text("Archive User Account?", color = p.textPrimary) },
            text = { Text("Archive ${u.name} (${u.email})? Order & invoice records remain preserved.", color = p.textSecondary) },
            confirmButton = {
                Button(
                    onClick = {
                        vm.adminDeleteUser(u.id)
                        deleteUserTarget = null
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = p.danger, contentColor = p.accentFg),
                ) { Text("Archive User") }
            },
            dismissButton = { TextButton(onClick = { deleteUserTarget = null }) { Text("Cancel") } },
        )
    }

    editGatewayTarget?.let { gw ->
        EditGatewaySheet(
            gateway = gw,
            busy = state.busyAction,
            onDismiss = { editGatewayTarget = null },
            onSave = { en, mode, desc ->
                vm.adminUpdateGateway(gw.driver, en, mode, desc) { editGatewayTarget = null }
            },
        )
    }

    if (showAddProjectSheet) {
        AddPortfolioProjectSheet(
            busy = state.busyAction,
            onDismiss = { showAddProjectSheet = false },
            onSave = { name, role, metric, scale, summary, outcome, stackCsv, liveUrl, repoUrl ->
                vm.adminCreatePortfolioProject(name, role, metric, scale, summary, outcome, stackCsv, liveUrl, repoUrl) {
                    showAddProjectSheet = false
                }
            },
        )
    }

    if (showAddHighlightSheet) {
        AddPortfolioHighlightSheet(
            kinds = state.adminPortfolioCms?.highlightKinds ?: emptyList(),
            busy = state.busyAction,
            onDismiss = { showAddHighlightSheet = false },
            onSave = { kind, title, summary, badge, metric ->
                vm.adminCreatePortfolioHighlight(kind, title, summary, badge, metric) {
                    showAddHighlightSheet = false
                }
            },
        )
    }

    if (showAddBrainEntrySheet) {
        AddAiBrainEntrySheet(
            categories = state.adminBrainOverview?.categories ?: emptyList(),
            busy = state.busyAction,
            onDismiss = { showAddBrainEntrySheet = false },
            onSave = { cat, title, content, kw ->
                vm.adminCreateBrainEntry(cat, title, content, kw) {
                    showAddBrainEntrySheet = false
                }
            },
        )
    }

    deletePackageTarget?.let { pkg ->
        AlertDialog(
            onDismissRequest = { deletePackageTarget = null },
            containerColor = p.surface,
            title = { Text("Delete Package?", color = p.textPrimary) },
            text = { Text("Remove “${pkg.name}” from Store? Existing buyer licenses remain preserved.", color = p.textSecondary) },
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
                    Text("Return “${pkg.name}” to draft with feedback:", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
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
private fun PackageListingCard(
    pkg: SellerProductDto,
    isReviewQueue: Boolean,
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
            Text("Note: $note", style = MaterialTheme.typography.labelSmall, color = p.amberInk)
        }
        Spacer(Modifier.height(10.dp))
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            if (isReviewQueue) {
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
                onDelete?.let {
                    OutlinedButton(
                        onClick = it,
                        border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) { Text("Delete", fontSize = 11.sp, color = p.dangerInk) }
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
private fun CreatePackageSheet(
    categories: List<ProductCategoryDto>,
    canPublishDirectly: Boolean = false,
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
                Text("NEW PACKAGE", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                Text("Publish to Store", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            }
            item {
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Package Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(6.dp))
                OutlinedTextField(value = tagline, onValueChange = { tagline = it }, label = { Text("Short Tagline *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.height(6.dp))
                OutlinedTextField(value = description, onValueChange = { description = it }, label = { Text("Description (Markdown) *") }, minLines = 3, modifier = Modifier.fillMaxWidth())
            }
            item {
                Text("PRICING & LICENSE", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                Spacer(Modifier.height(4.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    listOf("one_time" to "Paid", "free" to "Free ($0)").forEach { (key, label) ->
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
                        OutlinedTextField(
                            value = priceUsdText,
                            onValueChange = { priceUsdText = it },
                            label = { Text("Price (USD)") },
                            singleLine = true,
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            modifier = Modifier.weight(1f),
                        )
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
                    val primaryStatus = if (canPublishDirectly) "published" else "submitted"
                    val primaryLabel = if (busy) "Saving..." else if (canPublishDirectly) "Publish Live" else "Submit"
                    Button(
                        onClick = { onCreate(name, tagline, description, pricingModel, parsedPrice, licenseType, version, selectedCatId, primaryStatus) },
                        enabled = valid,
                        modifier = Modifier.weight(1f),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) { Text(primaryLabel, fontWeight = FontWeight.Bold) }
                }
            }
        }
    }
}

@Composable
private fun AuthCardScreen(state: DevFolioUiState, vm: AppViewModel) {
    val p = LocalDevFolioPalette.current
    val isRegister = state.authRegisterMode
    var publishEnabled by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var passwordVisible by remember { mutableStateOf(false) }

    val canSubmit = !state.authBusy
        && email.trim().contains("@")
        && password.length >= 6
        && (!isRegister || name.trim().length >= 2)

    fun submit() {
        if (!canSubmit) return
        if (isRegister) {
            vm.registerAccount(
                name = name,
                email = email,
                password = password,
                accountType = if (publishEnabled) "seller" else "user",
            )
        } else {
            vm.signIn(email, password)
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(horizontal = 20.dp, vertical = 24.dp),
        verticalArrangement = Arrangement.spacedBy(16.dp),
    ) {
        item {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Box(
                    modifier = Modifier
                        .size(48.dp)
                        .clip(RoundedCornerShape(14.dp))
                        .background(p.accentSoft)
                        .border(1.dp, p.accentBorder, RoundedCornerShape(14.dp)),
                    contentAlignment = Alignment.Center,
                ) {
                    Text(
                        text = ">_",
                        fontFamily = FontFamily.Monospace,
                        fontWeight = FontWeight.ExtraBold,
                        fontSize = 18.sp,
                        color = p.accentInk,
                    )
                }
                Text(
                    text = if (isRegister) "Create account" else "Welcome back",
                    style = MaterialTheme.typography.headlineMedium,
                    fontWeight = FontWeight.Bold,
                    color = p.textPrimary,
                )
                Text(
                    text = if (isRegister) {
                        "Access orders, license downloads, reviews, and storefront publishing."
                    } else {
                        "Sign in to manage your orders, licenses, and account."
                    },
                    style = MaterialTheme.typography.bodyMedium,
                    color = p.textSecondary,
                )
            }
        }

        item {
            DevFolioCard(accentBorder = true) {
                // Clean Segmented Switcher
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(12.dp))
                        .background(p.subtle)
                        .border(1.dp, p.borderHairline, RoundedCornerShape(12.dp))
                        .padding(4.dp),
                    horizontalArrangement = Arrangement.spacedBy(4.dp),
                ) {
                    listOf(false to "Sign In", true to "Create Account").forEach { (reg, label) ->
                        val active = isRegister == reg
                        Surface(
                            modifier = Modifier
                                .weight(1f)
                                .height(38.dp)
                                .clip(RoundedCornerShape(9.dp))
                                .clickable { vm.setAuthRegisterMode(reg) },
                            shape = RoundedCornerShape(9.dp),
                            color = if (active) p.surface else Color.Transparent,
                            border = if (active) BorderStroke(1.dp, p.borderStrong) else null,
                        ) {
                            Box(contentAlignment = Alignment.Center) {
                                Text(
                                    text = label,
                                    fontSize = 13.sp,
                                    fontWeight = if (active) FontWeight.Bold else FontWeight.Medium,
                                    color = if (active) p.textPrimary else p.textMuted,
                                )
                            }
                        }
                    }
                }

                Spacer(Modifier.height(14.dp))

                state.authError?.let {
                    ErrorBanner(it)
                    Spacer(Modifier.height(12.dp))
                }

                if (isRegister) {
                    OutlinedTextField(
                        value = name,
                        onValueChange = { name = it },
                        label = { Text("Full Name") },
                        leadingIcon = { Icon(Icons.Rounded.PersonOutline, contentDescription = null, tint = p.textMuted) },
                        singleLine = true,
                        keyboardOptions = KeyboardOptions(imeAction = ImeAction.Next),
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(13.dp),
                    )
                    Spacer(Modifier.height(10.dp))
                }

                OutlinedTextField(
                    value = email,
                    onValueChange = { email = it },
                    label = { Text("Email") },
                    leadingIcon = { Icon(Icons.Rounded.MailOutline, contentDescription = null, tint = p.textMuted) },
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(
                        keyboardType = KeyboardType.Email,
                        imeAction = ImeAction.Next,
                    ),
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(13.dp),
                )
                Spacer(Modifier.height(10.dp))
                OutlinedTextField(
                    value = password,
                    onValueChange = { password = it },
                    label = { Text("Password") },
                    leadingIcon = { Icon(Icons.Rounded.Lock, contentDescription = null, tint = p.textMuted) },
                    visualTransformation = if (passwordVisible) VisualTransformation.None else PasswordVisualTransformation(),
                    trailingIcon = {
                        IconButton(onClick = { passwordVisible = !passwordVisible }) {
                            Icon(
                                imageVector = if (passwordVisible) Icons.Rounded.VisibilityOff else Icons.Rounded.Visibility,
                                contentDescription = if (passwordVisible) "Hide password" else "Show password",
                                tint = p.textMuted,
                            )
                        }
                    },
                    singleLine = true,
                    keyboardOptions = KeyboardOptions(
                        keyboardType = KeyboardType.Password,
                        imeAction = ImeAction.Done,
                    ),
                    keyboardActions = KeyboardActions(onDone = { submit() }),
                    modifier = Modifier.fillMaxWidth(),
                    shape = RoundedCornerShape(13.dp),
                )

                if (isRegister) {
                    Spacer(Modifier.height(12.dp))
                    Surface(
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(13.dp),
                        color = p.subtle,
                        border = BorderStroke(1.dp, p.borderHairline),
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 10.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.SpaceBetween,
                        ) {
                            Column(modifier = Modifier.weight(1f).padding(end = 8.dp)) {
                                Text("Publish packages on Store", style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.SemiBold, color = p.textPrimary)
                                Text("Enable storefront listing & payouts", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                            }
                            Switch(checked = publishEnabled, onCheckedChange = { publishEnabled = it })
                        }
                    }
                }

                Spacer(Modifier.height(16.dp))
                Button(
                    onClick = { submit() },
                    enabled = canSubmit,
                    modifier = Modifier.fillMaxWidth().height(50.dp),
                    shape = RoundedCornerShape(13.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    Text(
                        text = when {
                            state.authBusy -> "Please wait..."
                            isRegister -> "Create Account"
                            else -> "Sign In"
                        },
                        fontWeight = FontWeight.Bold,
                        fontSize = 14.sp,
                    )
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
            Text("Moderate Review", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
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
                label = { Text("Public Reply") },
                minLines = 3,
                modifier = Modifier.fillMaxWidth(),
            )
            Button(
                onClick = { onSave(status, verified, featured, reply) },
                modifier = Modifier.fillMaxWidth(),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) {
                Text("Save Changes", fontWeight = FontWeight.Bold)
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AdminLiveSupportChatSheet(
    conv: AiConversationDto,
    replying: Boolean,
    onDismiss: () -> Unit,
    onRefresh: () -> Unit,
    onSendReply: (String) -> Unit,
    onUpdateStatus: (String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var draft by remember(conv.publicId) { mutableStateOf("") }
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    val listState = rememberLazyListState()

    LaunchedEffect(conv.messages.size) {
        if (conv.messages.isNotEmpty()) {
            listState.animateScrollToItem(conv.messages.lastIndex)
        }
    }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = p.surface,
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .fillMaxHeight(0.88f)
                .padding(horizontal = 16.dp)
                .padding(bottom = 16.dp),
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = conv.visitorName ?: "Website Visitor",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold,
                        color = p.textPrimary,
                    )
                    Text(
                        text = listOfNotNull(
                            conv.shortRef,
                            conv.visitorEmail?.takeIf { it.isNotBlank() },
                            conv.clientPhone?.takeIf { it.isNotBlank() },
                        ).joinToString(" · "),
                        style = MaterialTheme.typography.labelSmall,
                        color = p.textMuted,
                    )
                }
                IconButton(onClick = onRefresh) {
                    Icon(Icons.Rounded.Refresh, contentDescription = "Refresh thread", tint = p.accent)
                }
            }

            Spacer(Modifier.height(6.dp))
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                if (conv.isAuthenticatedMember) {
                    StatusPill("Verified Member", PillTone.Accent)
                }
                StatusPill(
                    if (conv.visitorIsOnline) "● Online Now" else "Away",
                    if (conv.visitorIsOnline) PillTone.Accent else PillTone.Neutral,
                )
                StatusPill(
                    when (conv.status) {
                        "human_handoff" -> "Live Handoff"
                        "resolved" -> "Resolved"
                        else -> "AI Active"
                    },
                    if (conv.status == "human_handoff") PillTone.Amber else PillTone.Neutral,
                )
                conv.pricingEstimate?.formattedUsd?.takeIf { it.isNotBlank() }?.let { est ->
                    StatusPill(est, PillTone.Amber)
                }
            }

            Spacer(Modifier.height(8.dp))
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                OutlinedButton(
                    onClick = { onUpdateStatus("resolved") },
                    modifier = Modifier.weight(1f),
                    contentPadding = PaddingValues(horizontal = 8.dp, vertical = 4.dp),
                ) {
                    Icon(Icons.Rounded.CheckCircleOutline, contentDescription = null, modifier = Modifier.size(14.dp), tint = p.accent)
                    Spacer(Modifier.width(4.dp))
                    Text("Mark Resolved", fontSize = 11.sp, color = p.textPrimary)
                }
                OutlinedButton(
                    onClick = { onUpdateStatus("ai_active") },
                    modifier = Modifier.weight(1f),
                    contentPadding = PaddingValues(horizontal = 8.dp, vertical = 4.dp),
                ) {
                    Icon(Icons.Rounded.SmartToy, contentDescription = null, modifier = Modifier.size(14.dp), tint = p.accentInk)
                    Spacer(Modifier.width(4.dp))
                    Text("Resume AI", fontSize = 11.sp, color = p.textPrimary)
                }
            }

            Spacer(Modifier.height(10.dp))
            HorizontalDivider(color = p.borderHairline)
            Spacer(Modifier.height(8.dp))

            LazyColumn(
                state = listState,
                modifier = Modifier.weight(1f).fillMaxWidth(),
                verticalArrangement = Arrangement.spacedBy(8.dp),
                contentPadding = PaddingValues(vertical = 4.dp),
            ) {
                items(conv.messages, key = { "adm_msg_${it.id}" }) { msg ->
                    val isAdminMsg = msg.isHumanAdmin
                    val isSystemMsg = msg.isSystem
                    val bubbleBg = when {
                        isAdminMsg -> p.accent
                        isSystemMsg -> p.subtle
                        msg.isAi -> p.accentSoft
                        else -> p.elevated
                    }
                    val bubbleText = if (isAdminMsg) p.accentFg else p.textPrimary
                    val senderLabel = msg.senderName?.takeIf { it.isNotBlank() } ?: when {
                        msg.isVisitor -> conv.visitorName ?: "Customer"
                        msg.isHumanAdmin -> "Shamim (Admin)"
                        msg.isSystem -> "System"
                        else -> "AI Brain"
                    }

                    Column(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalAlignment = when {
                            isAdminMsg -> Alignment.End
                            isSystemMsg -> Alignment.CenterHorizontally
                            else -> Alignment.Start
                        },
                    ) {
                        Text(
                            text = senderLabel,
                            style = MaterialTheme.typography.labelSmall,
                            color = p.textMuted,
                            modifier = Modifier.padding(horizontal = 4.dp, vertical = 2.dp),
                        )
                        Surface(
                            shape = RoundedCornerShape(14.dp),
                            color = bubbleBg,
                            border = if (isAdminMsg) null else BorderStroke(1.dp, p.borderHairline),
                            modifier = Modifier.widthIn(max = 310.dp),
                        ) {
                            Text(
                                text = msg.body,
                                style = MaterialTheme.typography.bodySmall,
                                color = bubbleText,
                                modifier = Modifier.padding(horizontal = 12.dp, vertical = 9.dp),
                            )
                        }
                    }
                }
            }

            Spacer(Modifier.height(8.dp))
            HorizontalDivider(color = p.borderHairline)
            Spacer(Modifier.height(8.dp))

            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                OutlinedTextField(
                    value = draft,
                    onValueChange = { draft = it },
                    placeholder = { Text("Reply live to customer...", fontSize = 12.sp) },
                    maxLines = 3,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.weight(1f),
                )
                FilledIconButton(
                    onClick = {
                        val toSend = draft
                        draft = ""
                        onSendReply(toSend)
                    },
                    enabled = draft.isNotBlank() && !replying,
                    colors = IconButtonDefaults.filledIconButtonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    if (replying) {
                        CircularProgressIndicator(modifier = Modifier.size(18.dp), strokeWidth = 2.dp, color = p.accentFg)
                    } else {
                        Icon(Icons.AutoMirrored.Rounded.Send, contentDescription = "Send Support Reply")
                    }
                }
            }
        }
    }
}
