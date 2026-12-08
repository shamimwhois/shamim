package com.shamimstack.devfolio.ui.components

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Article
import androidx.compose.material.icons.automirrored.rounded.Logout
import androidx.compose.material.icons.automirrored.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppTab
import com.shamimstack.devfolio.ui.DevFolioUiState

private data class SidebarItemSpec(
    val key: String,
    val title: String,
    val subtitle: String? = null,
    val icon: ImageVector,
    val badge: String? = null,
    val badgeTone: PillTone = PillTone.Neutral,
)

private data class ThemeSwatch(
    val id: String,
    val label: String,
    val color: Color,
)

private val SIDEBAR_THEME_SWATCHES = listOf(
    ThemeSwatch("autonomous-emerald", "Emerald", Color(0xFF10B981)),
    ThemeSwatch("whaleforge-ocean", "Ocean", Color(0xFF38BDF8)),
    ThemeSwatch("neural-violet", "Violet", Color(0xFFA78BFA)),
    ThemeSwatch("command-amber", "Amber", Color(0xFFF59E0B)),
    ThemeSwatch("sentinel-crimson", "Crimson", Color(0xFFFB7185)),
    ThemeSwatch("monochrome-studio", "Mono", Color(0xFFA1A1AA)),
)

@Composable
fun AccountSidebarDrawerContent(
    state: DevFolioUiState,
    activeWorkspaceSection: String,
    onSelectWorkspaceSection: (String) -> Unit,
    onSelectTab: (AppTab) -> Unit,
    onOpenSignIn: () -> Unit,
    onOpenRegister: () -> Unit,
    onSetDarkTheme: (Boolean) -> Unit,
    onSelectThemePreset: (String) -> Unit,
    onSignOut: () -> Unit,
    onClose: () -> Unit,
    onPingServer: () -> Unit = {},
) {
    val p = LocalDevFolioPalette.current
    val user = state.user

    ModalDrawerSheet(
        modifier = Modifier.width(308.dp),
        drawerShape = RoundedCornerShape(topEnd = 24.dp, bottomEnd = 24.dp),
        drawerContainerColor = p.surface,
        drawerContentColor = p.textPrimary,
        drawerTonalElevation = 0.dp,
    ) {
        Column(modifier = Modifier.fillMaxSize()) {
            // Drawer Top Bar with Brand & Close Button
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(start = 18.dp, end = 10.dp, top = 14.dp, bottom = 8.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    Box(
                        modifier = Modifier
                            .size(28.dp)
                            .clip(RoundedCornerShape(8.dp))
                            .background(p.accentSoft)
                            .border(1.dp, p.accentBorder, RoundedCornerShape(8.dp)),
                        contentAlignment = Alignment.Center,
                    ) {
                        Text(
                            text = ">_",
                            fontFamily = FontFamily.Monospace,
                            fontWeight = FontWeight.ExtraBold,
                            fontSize = 11.sp,
                            color = p.accentInk,
                        )
                    }
                    Text(
                        text = "shamim",
                        fontFamily = FontFamily.Monospace,
                        fontWeight = FontWeight.ExtraBold,
                        fontSize = 15.sp,
                        color = p.textPrimary,
                    )
                }
                IconButton(onClick = onClose, modifier = Modifier.size(36.dp)) {
                    Icon(
                        imageVector = Icons.Rounded.Close,
                        contentDescription = "Close sidebar",
                        tint = p.textMuted,
                        modifier = Modifier.size(19.dp),
                    )
                }
            }

            // Scrollable Drawer Body
            LazyColumn(
                modifier = Modifier.weight(1f).fillMaxWidth(),
                contentPadding = PaddingValues(horizontal = 14.dp, vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(4.dp),
            ) {
                // Identity / Guest Welcome Card
                item {
                    Surface(
                        modifier = Modifier.fillMaxWidth().padding(bottom = 10.dp),
                        shape = RoundedCornerShape(18.dp),
                        color = p.subtle,
                        border = BorderStroke(1.dp, if (user != null) p.accentBorder else p.borderHairline),
                    ) {
                        Column(
                            modifier = Modifier
                                .fillMaxWidth()
                                .background(
                                    Brush.verticalGradient(
                                        colors = listOf(
                                            p.accent.copy(alpha = if (p.isDark) 0.14f else 0.08f),
                                            Color.Transparent,
                                        ),
                                    ),
                                )
                                .padding(14.dp),
                        ) {
                            if (user != null) {
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                                ) {
                                    Box(modifier = Modifier.size(46.dp)) {
                                        Box(
                                            modifier = Modifier
                                                .fillMaxSize()
                                                .clip(CircleShape)
                                                .background(p.accentSoft)
                                                .border(1.5.dp, p.accent, CircleShape),
                                            contentAlignment = Alignment.Center,
                                        ) {
                                            Text(
                                                text = user.initials.ifBlank { user.name.take(2).uppercase() },
                                                style = MaterialTheme.typography.titleMedium,
                                                fontWeight = FontWeight.Bold,
                                                color = p.accentInk,
                                            )
                                        }
                                        Box(
                                            modifier = Modifier
                                                .align(Alignment.BottomEnd)
                                                .size(12.dp)
                                                .clip(CircleShape)
                                                .background(p.accent)
                                                .border(2.dp, p.surface, CircleShape),
                                        )
                                    }
                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(
                                            text = user.name,
                                            style = MaterialTheme.typography.titleMedium,
                                            fontWeight = FontWeight.Bold,
                                            color = p.textPrimary,
                                            maxLines = 1,
                                            overflow = TextOverflow.Ellipsis,
                                        )
                                        Spacer(Modifier.height(2.dp))
                                        Text(
                                            text = user.email,
                                            style = MaterialTheme.typography.labelSmall,
                                            color = p.textMuted,
                                            maxLines = 1,
                                            overflow = TextOverflow.Ellipsis,
                                        )
                                    }
                                }
                            } else {
                                Text(
                                    text = "Your Account",
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.Bold,
                                    color = p.textPrimary,
                                )
                                Spacer(Modifier.height(3.dp))
                                Text(
                                    text = "Sign in to access orders, license keys, drafts, and store tools.",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = p.textSecondary,
                                )
                                Spacer(Modifier.height(12.dp))
                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                                ) {
                                    Button(
                                        onClick = onOpenSignIn,
                                        modifier = Modifier.weight(1f).height(40.dp),
                                        shape = RoundedCornerShape(11.dp),
                                        contentPadding = PaddingValues(horizontal = 10.dp),
                                        colors = ButtonDefaults.buttonColors(
                                            containerColor = p.accent,
                                            contentColor = p.accentFg,
                                        ),
                                    ) {
                                        Text("Sign In", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                                    }
                                    OutlinedButton(
                                        onClick = onOpenRegister,
                                        modifier = Modifier.weight(1f).height(40.dp),
                                        shape = RoundedCornerShape(11.dp),
                                        contentPadding = PaddingValues(horizontal = 10.dp),
                                        border = BorderStroke(1.dp, p.borderStrong),
                                    ) {
                                        Text("Create", fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = p.textPrimary)
                                    }
                                }
                            }
                        }
                    }
                }

                // Signed-In Categorized Account Menu
                if (user != null) {
                    val groups = buildSidebarGroups(state)
                    groups.forEach { (header, items) ->
                        item(key = "hdr_$header") {
                            SidebarSectionHeader(header)
                        }
                        items.forEach { spec ->
                            item(key = "ws_${spec.key}") {
                                val selected = state.activeTab == AppTab.Workspace && activeWorkspaceSection == spec.key
                                SidebarMenuRow(
                                    title = spec.title,
                                    subtitle = spec.subtitle,
                                    icon = spec.icon,
                                    selected = selected,
                                    badge = spec.badge,
                                    badgeTone = spec.badgeTone,
                                    onClick = { onSelectWorkspaceSection(spec.key) },
                                )
                            }
                        }
                    }
                }

                // Explore / Main App Shortcuts
                item(key = "hdr_explore") {
                    SidebarSectionHeader("EXPLORE")
                }
                val exploreItems = listOf(
                    Triple(AppTab.Portfolio, "Home", Icons.Rounded.Home),
                    Triple(AppTab.Marketplace, "Store", Icons.Rounded.ShoppingBag),
                    Triple(AppTab.AiBrain, "AI Chat", Icons.Rounded.AutoAwesome),
                    Triple(AppTab.Blog, "Writing", Icons.AutoMirrored.Rounded.Article),
                )
                exploreItems.forEach { (tab, title, icon) ->
                    item(key = "tab_${tab.name}") {
                        SidebarMenuRow(
                            title = title,
                            subtitle = null,
                            icon = icon,
                            selected = state.activeTab == tab,
                            badge = null,
                            onClick = { onSelectTab(tab) },
                        )
                    }
                }

                // Appearance Studio (Dark/Light + 6 Accent Swatches)
                item(key = "hdr_appearance") {
                    SidebarSectionHeader("APPEARANCE")
                }
                item(key = "appearance_card") {
                    Surface(
                        modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp),
                        shape = RoundedCornerShape(14.dp),
                        color = p.subtle,
                        border = BorderStroke(1.dp, p.borderHairline),
                    ) {
                        Column(
                            modifier = Modifier.padding(12.dp),
                            verticalArrangement = Arrangement.spacedBy(10.dp),
                        ) {
                            // Mode segmented toggle
                            Row(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .clip(RoundedCornerShape(10.dp))
                                    .background(p.canvas)
                                    .border(1.dp, p.borderHairline, RoundedCornerShape(10.dp))
                                    .padding(3.dp),
                                horizontalArrangement = Arrangement.spacedBy(4.dp),
                            ) {
                                ModeSegmentPill(
                                    label = "Dark",
                                    icon = Icons.Rounded.DarkMode,
                                    selected = state.darkTheme,
                                    onClick = { onSetDarkTheme(true) },
                                    modifier = Modifier.weight(1f),
                                )
                                ModeSegmentPill(
                                    label = "Light",
                                    icon = Icons.Rounded.LightMode,
                                    selected = !state.darkTheme,
                                    onClick = { onSetDarkTheme(false) },
                                    modifier = Modifier.weight(1f),
                                )
                            }

                            // Accent color swatches
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                SIDEBAR_THEME_SWATCHES.forEach { swatch ->
                                    val isSelected = state.themePreset == swatch.id
                                    Box(
                                        modifier = Modifier
                                            .size(32.dp)
                                            .clip(CircleShape)
                                            .border(
                                                width = if (isSelected) 2.dp else 1.dp,
                                                color = if (isSelected) p.textPrimary else p.borderHairline,
                                                shape = CircleShape,
                                            )
                                            .padding(3.dp)
                                            .clip(CircleShape)
                                            .background(swatch.color)
                                            .semantics(mergeDescendants = true) {
                                                contentDescription = swatch.label
                                                role = Role.RadioButton
                                                selected = isSelected
                                            }
                                            .clickable { onSelectThemePreset(swatch.id) },
                                        contentAlignment = Alignment.Center,
                                    ) {
                                        if (isSelected) {
                                            Icon(
                                                imageVector = Icons.Rounded.Check,
                                                contentDescription = null,
                                                tint = Color(0xFF0A0D11),
                                                modifier = Modifier.size(14.dp),
                                            )
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                // Real-Time Live Platform Connection Strip
                item {
                    Spacer(Modifier.height(6.dp))
                    Surface(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(14.dp))
                            .clickable { onPingServer() },
                        shape = RoundedCornerShape(14.dp),
                        color = p.subtle,
                        border = BorderStroke(
                            1.dp,
                            if (state.apiConnected) p.accentBorder else p.borderHairline,
                        ),
                    ) {
                        Column(
                            modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 10.dp),
                            verticalArrangement = Arrangement.spacedBy(4.dp),
                        ) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Row(
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                                ) {
                                    Box(
                                        modifier = Modifier
                                            .size(8.dp)
                                            .clip(CircleShape)
                                            .background(if (state.apiConnected) p.accent else p.amber),
                                    )
                                    Text(
                                        text = if (state.apiConnected) {
                                            val ms = state.apiLatencyMs?.let { " · ${it}ms" } ?: ""
                                            "LIVE$ms"
                                        } else {
                                            "CONNECTING"
                                        },
                                        style = MaterialTheme.typography.labelSmall,
                                        fontWeight = FontWeight.Bold,
                                        color = if (state.apiConnected) p.accentInk else p.amberInk,
                                    )
                                }
                                Text(
                                    text = "v${state.serverVersion}",
                                    style = MaterialTheme.typography.labelSmall,
                                    fontFamily = FontFamily.Monospace,
                                    color = p.textMuted,
                                )
                            }
                            Text(
                                text = state.apiBaseUrl,
                                style = MaterialTheme.typography.labelSmall,
                                fontFamily = FontFamily.Monospace,
                                color = p.textPrimary,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                            Text(
                                text = buildString {
                                    append("shamimstack.com")
                                    if (state.phpVersion.isNotBlank()) append(" · PHP ${state.phpVersion}")
                                    append(" · Tap to ping")
                                },
                                style = MaterialTheme.typography.labelSmall.copy(fontSize = 10.sp),
                                color = p.textMuted,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                        }
                    }
                }

                item { Spacer(Modifier.height(12.dp)) }
            }

            // Pinned Sign Out Footer when authenticated
            if (user != null) {
                HorizontalDivider(color = p.borderHairline)
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .clickable { onSignOut() }
                        .padding(horizontal = 18.dp, vertical = 14.dp),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    Box(
                        modifier = Modifier
                            .size(34.dp)
                            .clip(RoundedCornerShape(10.dp))
                            .background(p.dangerSoft),
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(
                            imageVector = Icons.AutoMirrored.Rounded.Logout,
                            contentDescription = "Sign Out",
                            tint = p.dangerInk,
                            modifier = Modifier.size(18.dp),
                        )
                    }
                    Column(modifier = Modifier.weight(1f)) {
                        Text(
                            text = "Sign Out",
                            style = MaterialTheme.typography.titleMedium.copy(fontSize = 14.sp),
                            color = p.dangerInk,
                        )
                        Text(
                            text = "Disconnect this device session",
                            style = MaterialTheme.typography.labelSmall,
                            color = p.textMuted,
                        )
                    }
                }
            }
        }
    }
}

private fun buildSidebarGroups(state: DevFolioUiState): List<Pair<String, List<SidebarItemSpec>>> {
    val user = state.user ?: return emptyList()
    return when {
        user.isAdmin -> listOf(
            "OPERATIONS" to listOf(
                SidebarItemSpec(
                    key = "overview_mgmt",
                    title = "Overview",
                    subtitle = "Revenue, ratings & activity",
                    icon = Icons.Rounded.Dashboard,
                ),
                SidebarItemSpec(
                    key = "pkg_queue",
                    title = "Package Queue",
                    subtitle = "Store submissions & catalog",
                    icon = Icons.Rounded.Inventory2,
                    badge = state.adminReviewQueueProducts.size.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Amber,
                ),
                SidebarItemSpec(
                    key = "all_orders",
                    title = "All Orders",
                    subtitle = "Invoices & manual transfers",
                    icon = Icons.AutoMirrored.Rounded.ReceiptLong,
                    badge = state.adminOrders.size.takeIf { it > 0 }?.toString(),
                ),
                SidebarItemSpec(
                    key = "gateways",
                    title = "Payment Gateways",
                    subtitle = "Stripe, Binance, Crypto & MFS",
                    icon = Icons.Rounded.AccountBalanceWallet,
                    badge = state.adminGateways.size.takeIf { it > 0 }?.toString(),
                ),
            ),
            "COMMUNITY & SUPPORT" to listOf(
                SidebarItemSpec(
                    key = "reviews",
                    title = "Reviews & Invites",
                    subtitle = "Moderation & client links",
                    icon = Icons.Rounded.StarRate,
                    badge = state.adminReviewCounts.pending.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Amber,
                ),
                SidebarItemSpec(
                    key = "inquiries",
                    title = "Inquiries",
                    subtitle = "Project & hiring leads",
                    icon = Icons.Rounded.MailOutline,
                    badge = state.adminInquiries.size.takeIf { it > 0 }?.toString(),
                ),
                SidebarItemSpec(
                    key = "inbox",
                    title = "Live Inbox",
                    subtitle = "AI & Telegram conversations",
                    icon = Icons.Rounded.Forum,
                    badge = state.workspaceMetrics?.activeHandoffs?.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Accent,
                ),
                SidebarItemSpec(
                    key = "members",
                    title = "Members",
                    subtitle = "Accounts & publishing access",
                    icon = Icons.Rounded.Group,
                    badge = state.adminUsers.size.takeIf { it > 0 }?.toString(),
                ),
            ),
            "ACCOUNT" to listOf(
                SidebarItemSpec(
                    key = "profile",
                    title = "Profile & Devices",
                    subtitle = "Personal info & active devices",
                    icon = Icons.Rounded.ManageAccounts,
                    badge = state.myDevices.size.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Accent,
                ),
            ),
        )

        user.isSeller -> listOf(
            "STUDIO" to listOf(
                SidebarItemSpec(
                    key = "overview_creator",
                    title = "Overview",
                    subtitle = "Earnings & storefront stats",
                    icon = Icons.Rounded.Dashboard,
                ),
                SidebarItemSpec(
                    key = "my_packages",
                    title = "My Packages",
                    subtitle = "Publish & manage listings",
                    icon = Icons.Rounded.Inventory2,
                    badge = state.sellerProducts.size.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Accent,
                ),
                SidebarItemSpec(
                    key = "my_posts",
                    title = "Articles",
                    subtitle = "Changelogs & engineering posts",
                    icon = Icons.Rounded.EditNote,
                    badge = state.myPosts.size.takeIf { it > 0 }?.toString(),
                ),
            ),
            "ACCOUNT" to listOf(
                SidebarItemSpec(
                    key = "orders",
                    title = "Orders & Licenses",
                    subtitle = "Purchases & download keys",
                    icon = Icons.AutoMirrored.Rounded.ReceiptLong,
                    badge = state.buyerOrders.size.takeIf { it > 0 }?.toString(),
                ),
                SidebarItemSpec(
                    key = "profile",
                    title = "Profile & Devices",
                    subtitle = "Personal info & connected devices",
                    icon = Icons.Rounded.ManageAccounts,
                    badge = state.myDevices.size.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Accent,
                ),
            ),
        )

        else -> listOf(
            "ACCOUNT" to listOf(
                SidebarItemSpec(
                    key = "overview_personal",
                    title = "Overview",
                    subtitle = "Summary & quick actions",
                    icon = Icons.Rounded.Dashboard,
                ),
                SidebarItemSpec(
                    key = "orders",
                    title = "Orders & Licenses",
                    subtitle = "Invoices, keys & reviews",
                    icon = Icons.AutoMirrored.Rounded.ReceiptLong,
                    badge = state.buyerOrders.size.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Accent,
                ),
                SidebarItemSpec(
                    key = "my_posts",
                    title = "My Drafts",
                    subtitle = "Saved notes & writing",
                    icon = Icons.Rounded.EditNote,
                    badge = state.myPosts.size.takeIf { it > 0 }?.toString(),
                ),
                SidebarItemSpec(
                    key = "profile",
                    title = "Profile & Devices",
                    subtitle = "Personal info & active devices",
                    icon = Icons.Rounded.ManageAccounts,
                    badge = state.myDevices.size.takeIf { it > 0 }?.toString(),
                    badgeTone = PillTone.Accent,
                ),
            ),
        )
    }
}

@Composable
private fun SidebarSectionHeader(title: String) {
    val p = LocalDevFolioPalette.current
    Text(
        text = title,
        style = MaterialTheme.typography.labelSmall.copy(
            fontWeight = FontWeight.Bold,
            letterSpacing = 1.1.sp,
        ),
        color = p.textMuted,
        modifier = Modifier.padding(start = 8.dp, top = 10.dp, bottom = 4.dp),
    )
}

@Composable
private fun SidebarMenuRow(
    title: String,
    subtitle: String?,
    icon: ImageVector,
    selected: Boolean,
    badge: String?,
    badgeTone: PillTone = PillTone.Neutral,
    onClick: () -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val containerColor = if (selected) p.accentSoft else Color.Transparent
    val borderStroke = if (selected) BorderStroke(1.dp, p.accentBorder) else null

    Surface(
        modifier = Modifier
            .fillMaxWidth()
            .defaultMinSize(minHeight = 46.dp)
            .clip(RoundedCornerShape(12.dp))
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(12.dp),
        color = containerColor,
        border = borderStroke,
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 10.dp, vertical = 9.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            // 3dp Left Accent Indicator Bar on Active Item
            Box(
                modifier = Modifier
                    .width(3.dp)
                    .height(22.dp)
                    .clip(RoundedCornerShape(99.dp))
                    .background(if (selected) p.accent else Color.Transparent),
            )
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = if (selected) p.accentInk else p.textSecondary,
                modifier = Modifier.size(19.dp),
            )
            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = title,
                    style = MaterialTheme.typography.bodyMedium.copy(
                        fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                    ),
                    color = if (selected) p.accentInk else p.textPrimary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                )
                if (!subtitle.isNullOrBlank()) {
                    Text(
                        text = subtitle,
                        style = MaterialTheme.typography.labelSmall,
                        color = p.textMuted,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                }
            }
            if (!badge.isNullOrBlank()) {
                StatusPill(text = badge, tone = if (selected) PillTone.Accent else badgeTone)
            }
        }
    }
}

@Composable
private fun ModeSegmentPill(
    label: String,
    icon: ImageVector,
    selected: Boolean,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val p = LocalDevFolioPalette.current
    Surface(
        modifier = modifier
            .height(34.dp)
            .clip(RoundedCornerShape(8.dp))
            .clickable(onClick = onClick),
        shape = RoundedCornerShape(8.dp),
        color = if (selected) p.accent else Color.Transparent,
    ) {
        Row(
            modifier = Modifier.fillMaxSize(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.Center,
        ) {
            Icon(
                imageVector = icon,
                contentDescription = null,
                tint = if (selected) p.accentFg else p.textSecondary,
                modifier = Modifier.size(15.dp),
            )
            Spacer(Modifier.width(5.dp))
            Text(
                text = label,
                fontSize = 12.sp,
                fontWeight = if (selected) FontWeight.Bold else FontWeight.Medium,
                color = if (selected) p.accentFg else p.textSecondary,
            )
        }
    }
}
