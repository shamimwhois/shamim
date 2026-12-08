package com.shamimstack.devfolio

import android.Manifest
import android.content.Intent
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.Crossfade
import androidx.compose.animation.core.tween
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.animation.slideInVertically
import androidx.compose.animation.slideOutVertically
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Article
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.view.WindowCompat
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import com.shamimstack.devfolio.core.model.*
import com.shamimstack.devfolio.core.network.DevFolioClient
import com.shamimstack.devfolio.core.notifications.NotificationHelper
import com.shamimstack.devfolio.core.security.EncryptedTokenVault
import com.shamimstack.devfolio.core.theme.DevFolioTheme
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppTab
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.AccountSidebarDrawerContent
import com.shamimstack.devfolio.ui.components.RatingDistributionCard
import com.shamimstack.devfolio.ui.components.ReviewCardItem
import com.shamimstack.devfolio.ui.screens.*
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.launch

data class NotificationDeepLink(
    val notificationId: Int = 0,
    val section: String? = null,
    val conversationPublicId: String? = null,
    val targetTab: String? = null,
)

class MainActivity : ComponentActivity() {
    private val pendingDeepLink = MutableStateFlow<NotificationDeepLink?>(null)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        NotificationHelper.ensureChannels(applicationContext)
        captureDeepLink(intent)

        val vault = EncryptedTokenVault(applicationContext)
        val client = DevFolioClient(vault)

        setContent {
            val vm: AppViewModel = viewModel(
                factory = object : ViewModelProvider.Factory {
                    @Suppress("UNCHECKED_CAST")
                    override fun <T : ViewModel> create(modelClass: Class<T>): T = AppViewModel(vault, client) as T
                },
            )
            val state by vm.state.collectAsStateWithLifecycle()
            val deepLink by pendingDeepLink.collectAsStateWithLifecycle()
            val view = LocalView.current
            SideEffect {
                val controller = WindowCompat.getInsetsController(window, view)
                controller.isAppearanceLightStatusBars = !state.darkTheme
                controller.isAppearanceLightNavigationBars = !state.darkTheme
            }

            // Wire real Android system push notifications & WorkManager background sync
            LaunchedEffect(vm) {
                vm.onPushNotification = { notif ->
                    NotificationHelper.showPushNotification(applicationContext, notif)
                }
            }

            LaunchedEffect(state.user?.id) {
                if (state.user != null) {
                    NotificationHelper.scheduleBackgroundSync(applicationContext)
                } else {
                    NotificationHelper.cancelBackgroundSync(applicationContext)
                }
            }

            LaunchedEffect(deepLink, state.user?.id) {
                val link = deepLink ?: return@LaunchedEffect
                if (state.user != null) {
                    if (link.notificationId > 0) vm.markNotificationRead(link.notificationId)
                    vm.handleDeepLinkIntent(link.section, link.conversationPublicId, link.targetTab)
                    pendingDeepLink.value = null
                }
            }

            DevFolioTheme(darkTheme = state.darkTheme, presetId = state.themePreset) {
                DevFolioAppShell(state = state, vm = vm)
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        captureDeepLink(intent)
    }

    private fun captureDeepLink(intent: Intent?) {
        val extras = intent?.extras ?: return
        val section = extras.getString(NotificationHelper.EXTRA_WORKSPACE_SECTION)
        val convId = extras.getString(NotificationHelper.EXTRA_CONVERSATION_PUBLIC_ID)
        val targetTab = extras.getString(NotificationHelper.EXTRA_TARGET_TAB)
        val notifId = extras.getInt(NotificationHelper.EXTRA_NOTIFICATION_ID, 0)
        if (!section.isNullOrBlank() || !convId.isNullOrBlank() || !targetTab.isNullOrBlank()) {
            pendingDeepLink.value = NotificationDeepLink(
                notificationId = notifId,
                section = section,
                conversationPublicId = convId,
                targetTab = targetTab,
            )
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class, ExperimentalFoundationApi::class)
@Composable
fun DevFolioAppShell(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current
    val snackbarHostState = remember { SnackbarHostState() }
    val drawerState = rememberDrawerState(initialValue = DrawerValue.Closed)
    val scope = rememberCoroutineScope()
    var showDebugServerDialog by remember { mutableStateOf(false) }
    var showNotificationsSheet by remember { mutableStateOf(false) }

    // Request Android 13+ POST_NOTIFICATIONS runtime permission when signed in
    val notifPermissionLauncher = rememberLauncherForActivityResult(
        ActivityResultContracts.RequestPermission(),
    ) { granted ->
        if (granted) {
            NotificationHelper.ensureChannels(context)
        }
    }

    LaunchedEffect(state.user?.id) {
        if (
            state.user != null &&
            Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            !NotificationHelper.hasNotificationPermission(context)
        ) {
            delay(800L)
            notifPermissionLauncher.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
    }

    // Auto-dismiss floating foreground popup banner after 8 seconds
    LaunchedEffect(state.activePopupNotification?.id) {
        if (state.activePopupNotification != null) {
            delay(8000L)
            vm.dismissPopupNotification()
        }
    }

    val activeSection = remember(state.user, state.workspaceSection) {
        vm.resolvedWorkspaceSection()
    }

    LaunchedEffect(state.toastMessage) {
        val msg = state.toastMessage
        if (!msg.isNullOrBlank()) {
            snackbarHostState.showSnackbar(msg, duration = SnackbarDuration.Short)
            vm.clearToast()
        }
    }

    ModalNavigationDrawer(
        drawerState = drawerState,
        scrimColor = p.canvas.copy(alpha = 0.68f),
        drawerContent = {
            AccountSidebarDrawerContent(
                state = state,
                activeWorkspaceSection = activeSection,
                onSelectWorkspaceSection = { key ->
                    scope.launch { drawerState.close() }
                    vm.openWorkspaceSection(key)
                },
                onSelectTab = { tab ->
                    scope.launch { drawerState.close() }
                    vm.selectTab(tab)
                },
                onOpenSignIn = {
                    scope.launch { drawerState.close() }
                    vm.openAuthScreen(registerMode = false)
                },
                onOpenRegister = {
                    scope.launch { drawerState.close() }
                    vm.openAuthScreen(registerMode = true)
                },
                onSetDarkTheme = { isDark -> vm.setDarkTheme(isDark) },
                onSelectThemePreset = { preset -> vm.selectThemePreset(preset) },
                onSignOut = {
                    scope.launch { drawerState.close() }
                    vm.signOut()
                },
                onClose = {
                    scope.launch { drawerState.close() }
                },
                onPingServer = {
                    vm.pingHealth(showToastOnResult = true)
                },
            )
        },
    ) {
        Scaffold(
            containerColor = p.canvas,
            snackbarHost = {
                SnackbarHost(snackbarHostState) { data ->
                    Snackbar(
                        snackbarData = data,
                        shape = RoundedCornerShape(14.dp),
                        containerColor = p.elevated,
                        contentColor = p.textPrimary,
                        actionColor = p.accentInk,
                        modifier = Modifier
                            .padding(horizontal = 12.dp, vertical = 6.dp)
                            .border(1.dp, p.accentBorder, RoundedCornerShape(14.dp)),
                    )
                }
            },
            topBar = {
                Column {
                    TopAppBar(
                        colors = TopAppBarDefaults.topAppBarColors(
                            containerColor = p.surface,
                            titleContentColor = p.textPrimary,
                        ),
                        navigationIcon = {
                            IconButton(
                                onClick = {
                                    if (state.user != null) vm.loadWorkspaceData()
                                    scope.launch { drawerState.open() }
                                },
                            ) {
                                Icon(
                                    imageVector = Icons.Rounded.Menu,
                                    contentDescription = "Open menu",
                                    tint = p.textPrimary,
                                )
                            }
                        },
                        title = {
                            val titleModifier = if (BuildConfig.DEBUG) {
                                Modifier.combinedClickable(
                                    onClick = {},
                                    onLongClick = { showDebugServerDialog = true },
                                )
                            } else {
                                Modifier
                            }
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(2.dp),
                                modifier = titleModifier,
                            ) {
                                Text(
                                    text = ">_",
                                    fontFamily = FontFamily.Monospace,
                                    fontWeight = FontWeight.ExtraBold,
                                    fontSize = 16.sp,
                                    color = p.accent,
                                )
                                Text(
                                    text = " shamim",
                                    fontFamily = FontFamily.Monospace,
                                    fontWeight = FontWeight.ExtraBold,
                                    fontSize = 16.sp,
                                    color = p.textPrimary,
                                )
                            }
                        },
                        actions = {
                            if (state.user != null) {
                                IconButton(
                                    onClick = {
                                        vm.loadNotifications(initial = false)
                                        showNotificationsSheet = true
                                    },
                                ) {
                                    Box {
                                        Icon(
                                            imageVector = if (state.unreadNotificationsCount > 0) Icons.Rounded.NotificationsActive else Icons.Rounded.Notifications,
                                            contentDescription = "Notifications",
                                            tint = if (state.unreadNotificationsCount > 0) p.accent else p.textSecondary,
                                        )
                                        if (state.unreadNotificationsCount > 0) {
                                            Box(
                                                modifier = Modifier
                                                    .align(Alignment.TopEnd)
                                                    .offset(x = 4.dp, y = (-4).dp)
                                                    .defaultMinSize(minWidth = 16.dp, minHeight = 16.dp)
                                                    .clip(CircleShape)
                                                    .background(p.danger)
                                                    .padding(horizontal = 4.dp),
                                                contentAlignment = Alignment.Center,
                                            ) {
                                                Text(
                                                    text = if (state.unreadNotificationsCount > 99) "99+" else "${state.unreadNotificationsCount}",
                                                    fontSize = 9.sp,
                                                    fontWeight = FontWeight.Bold,
                                                    color = androidx.compose.ui.graphics.Color.White,
                                                )
                                            }
                                        }
                                    }
                                }
                            }
                            IconButton(onClick = { vm.refreshAll() }) {
                                Icon(Icons.Rounded.Refresh, contentDescription = "Refresh", tint = p.textSecondary)
                            }
                            IconButton(onClick = { vm.toggleTheme() }) {
                                Icon(
                                    imageVector = if (state.darkTheme) Icons.Rounded.LightMode else Icons.Rounded.DarkMode,
                                    contentDescription = "Toggle theme",
                                    tint = p.textSecondary,
                                )
                            }
                            val activeUser = state.user
                            if (activeUser != null) {
                                IconButton(
                                    onClick = {
                                        vm.loadWorkspaceData()
                                        scope.launch { drawerState.open() }
                                    },
                                ) {
                                    Box(
                                        modifier = Modifier
                                            .size(30.dp)
                                            .clip(CircleShape)
                                            .background(p.accentSoft)
                                            .border(1.dp, p.accentBorder, CircleShape),
                                        contentAlignment = Alignment.Center,
                                    ) {
                                        Text(
                                            text = activeUser.initials.ifBlank { activeUser.name.take(2).uppercase() },
                                            fontFamily = FontFamily.Monospace,
                                            fontWeight = FontWeight.Bold,
                                            fontSize = 11.sp,
                                            color = p.accentInk,
                                        )
                                    }
                                }
                            }
                        },
                    )
                    HorizontalDivider(thickness = 1.dp, color = p.borderHairline)
                }
            },
            bottomBar = {
                Column {
                    HorizontalDivider(thickness = 1.dp, color = p.borderHairline)
                    NavigationBar(
                        containerColor = p.surface,
                        tonalElevation = 0.dp,
                    ) {
                        AppTab.entries.forEach { tab ->
                            val isSelected = if (tab == AppTab.Workspace) {
                                state.activeTab == AppTab.Workspace || drawerState.isOpen
                            } else {
                                state.activeTab == tab && !drawerState.isOpen
                            }
                            val icon = when (tab) {
                                AppTab.Portfolio -> Icons.Rounded.Home
                                AppTab.Marketplace -> Icons.Rounded.ShoppingBag
                                AppTab.AiBrain -> Icons.Rounded.AutoAwesome
                                AppTab.Blog -> Icons.AutoMirrored.Rounded.Article
                                AppTab.Workspace -> Icons.Rounded.AccountCircle
                            }
                            NavigationBarItem(
                                modifier = Modifier.testTag("nav_${tab.name}"),
                                selected = isSelected,
                                onClick = {
                                    if (tab == AppTab.Workspace) {
                                        if (state.user != null) vm.loadWorkspaceData()
                                        scope.launch { drawerState.open() }
                                    } else {
                                        vm.selectTab(tab)
                                    }
                                },
                                icon = { Icon(icon, contentDescription = tab.label) },
                                label = {
                                    Text(
                                        text = tab.label,
                                        fontSize = 10.sp,
                                        fontWeight = if (isSelected) FontWeight.Bold else FontWeight.Medium,
                                        maxLines = 1,
                                    )
                                },
                                colors = NavigationBarItemDefaults.colors(
                                    selectedIconColor = p.accentInk,
                                    selectedTextColor = p.accentInk,
                                    indicatorColor = p.accentSoft,
                                    unselectedIconColor = p.textMuted,
                                    unselectedTextColor = p.textMuted,
                                ),
                            )
                        }
                    }
                }
            },
        ) { innerPadding ->
            Box(modifier = Modifier.fillMaxSize().padding(innerPadding)) {
                Crossfade(
                    targetState = state.activeTab,
                    animationSpec = tween(durationMillis = 160),
                    label = "main_tab_crossfade",
                ) { tab ->
                    when (tab) {
                        AppTab.Portfolio -> PortfolioScreen(state = state, vm = vm)
                        AppTab.Marketplace -> MarketplaceScreen(state = state, vm = vm)
                        AppTab.AiBrain -> AiBrainScreen(state = state, vm = vm)
                        AppTab.Blog -> BlogScreen(state = state, vm = vm)
                        AppTab.Workspace -> WorkspaceScreen(
                            state = state,
                            vm = vm,
                            activeSection = activeSection,
                            onOpenSidebar = {
                                if (state.user != null) vm.loadWorkspaceData()
                                scope.launch { drawerState.open() }
                            },
                        )
                    }
                }

                // Live Foreground Floating Popup Notification Banner
                val popup = state.activePopupNotification
                AnimatedVisibility(
                    visible = popup != null,
                    enter = slideInVertically(initialOffsetY = { -it }) + fadeIn(),
                    exit = slideOutVertically(targetOffsetY = { -it }) + fadeOut(),
                    modifier = Modifier
                        .align(Alignment.TopCenter)
                        .fillMaxWidth()
                        .padding(horizontal = 12.dp, vertical = 10.dp),
                ) {
                    if (popup != null) {
                        val borderColor = when (popup.severity) {
                            "urgent" -> p.danger
                            "warning" -> p.amber
                            else -> p.accentBorder
                        }
                        Surface(
                            shape = RoundedCornerShape(16.dp),
                            color = p.elevated,
                            border = BorderStroke(1.5.dp, borderColor),
                            shadowElevation = 10.dp,
                            modifier = Modifier
                                .fillMaxWidth()
                                .clickable { vm.handleNotificationClick(popup) },
                        ) {
                            Column(modifier = Modifier.padding(14.dp)) {
                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    verticalAlignment = Alignment.CenterVertically,
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                ) {
                                    Row(
                                        modifier = Modifier.weight(1f),
                                        verticalAlignment = Alignment.CenterVertically,
                                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                                    ) {
                                        Icon(
                                            imageVector = Icons.Rounded.NotificationsActive,
                                            contentDescription = null,
                                            tint = if (popup.severity == "urgent") p.danger else p.accent,
                                            modifier = Modifier.size(18.dp),
                                        )
                                        Text(
                                            text = popup.title,
                                            style = MaterialTheme.typography.titleSmall,
                                            fontWeight = FontWeight.Bold,
                                            color = p.textPrimary,
                                            maxLines = 1,
                                            overflow = TextOverflow.Ellipsis,
                                        )
                                    }
                                    IconButton(
                                        onClick = { vm.dismissPopupNotification() },
                                        modifier = Modifier.size(26.dp),
                                    ) {
                                        Icon(Icons.Rounded.Close, contentDescription = "Dismiss", tint = p.textMuted, modifier = Modifier.size(16.dp))
                                    }
                                }
                                Spacer(Modifier.height(4.dp))
                                Text(
                                    text = popup.body,
                                    style = MaterialTheme.typography.bodySmall,
                                    color = p.textSecondary,
                                    maxLines = 2,
                                    overflow = TextOverflow.Ellipsis,
                                )
                                Spacer(Modifier.height(8.dp))
                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.End,
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    TextButton(
                                        onClick = { vm.dismissPopupNotification() },
                                        contentPadding = PaddingValues(horizontal = 10.dp, vertical = 2.dp),
                                    ) {
                                        Text("Dismiss", fontSize = 11.sp, color = p.textMuted)
                                    }
                                    Spacer(Modifier.width(6.dp))
                                    Button(
                                        onClick = { vm.handleNotificationClick(popup) },
                                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp),
                                        shape = RoundedCornerShape(10.dp),
                                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                    ) {
                                        Text("Open & Reply", fontSize = 11.sp, fontWeight = FontWeight.Bold)
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    // Native Notifications Center Bottom Sheet
    if (showNotificationsSheet) {
        ModalBottomSheet(
            onDismissRequest = { showNotificationsSheet = false },
            containerColor = p.surface,
        ) {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(max = 560.dp)
                    .padding(horizontal = 16.dp)
                    .padding(bottom = 24.dp),
            ) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.SpaceBetween,
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Icon(Icons.Rounded.Notifications, contentDescription = null, tint = p.accent, modifier = Modifier.size(20.dp))
                        Column {
                            Text("Notifications", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = p.textPrimary)
                            Text(
                                "${state.unreadNotificationsCount} unread · Live sync active",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                        }
                    }
                    if (state.unreadNotificationsCount > 0) {
                        TextButton(onClick = { vm.markAllNotificationsRead() }) {
                            Text("Mark all read", fontSize = 12.sp, color = p.accentInk, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
                Spacer(Modifier.height(10.dp))
                if (state.notifications.isEmpty()) {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(vertical = 32.dp),
                        contentAlignment = Alignment.Center,
                    ) {
                        Column(horizontalAlignment = Alignment.CenterHorizontally) {
                            Icon(Icons.Rounded.DoneAll, contentDescription = null, tint = p.accent, modifier = Modifier.size(28.dp))
                            Spacer(Modifier.height(6.dp))
                            Text("All caught up!", style = MaterialTheme.typography.titleSmall, color = p.textPrimary)
                            Text(
                                "Live customer chats, hiring leads, orders & reviews pop up here automatically.",
                                style = MaterialTheme.typography.bodySmall,
                                color = p.textMuted,
                            )
                        }
                    }
                } else {
                    LazyColumn(
                        verticalArrangement = Arrangement.spacedBy(8.dp),
                        modifier = Modifier.fillMaxWidth(),
                    ) {
                        items(state.notifications, key = { "notif_${it.id}" }) { notif ->
                            Surface(
                                shape = RoundedCornerShape(14.dp),
                                color = if (notif.isRead) p.canvas else p.accentSoft,
                                border = BorderStroke(
                                    1.dp,
                                    if (notif.isRead) p.borderHairline else p.accentBorder,
                                ),
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .clickable {
                                        showNotificationsSheet = false
                                        vm.handleNotificationClick(notif)
                                    },
                            ) {
                                Column(modifier = Modifier.padding(12.dp)) {
                                    Row(
                                        modifier = Modifier.fillMaxWidth(),
                                        verticalAlignment = Alignment.CenterVertically,
                                        horizontalArrangement = Arrangement.SpaceBetween,
                                    ) {
                                        Text(
                                            text = notif.title,
                                            style = MaterialTheme.typography.labelLarge,
                                            fontWeight = FontWeight.Bold,
                                            color = p.textPrimary,
                                            maxLines = 1,
                                            overflow = TextOverflow.Ellipsis,
                                            modifier = Modifier.weight(1f),
                                        )
                                        if (!notif.isRead) {
                                            Box(
                                                modifier = Modifier
                                                    .size(8.dp)
                                                    .clip(CircleShape)
                                                    .background(p.accent),
                                            )
                                        }
                                    }
                                    Spacer(Modifier.height(3.dp))
                                    Text(
                                        text = notif.body,
                                        style = MaterialTheme.typography.bodySmall,
                                        color = p.textSecondary,
                                        maxLines = 3,
                                        overflow = TextOverflow.Ellipsis,
                                    )
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    // Hidden debug-only server connection dialog (accessible only via long-pressing brand title in debug builds)
    if (BuildConfig.DEBUG && showDebugServerDialog) {
        var urlDraft by remember(state.apiBaseUrl) { mutableStateOf(state.apiBaseUrl) }
        AlertDialog(
            onDismissRequest = { showDebugServerDialog = false },
            containerColor = p.surface,
            title = { Text("Server Connection", color = p.textPrimary) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    OutlinedTextField(
                        value = urlDraft,
                        onValueChange = { urlDraft = it },
                        label = { Text("API URL") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                    )
                    Row(
                        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                    ) {
                        val presets = buildList {
                            add("shamimstack.com" to "https://www.shamimstack.com/api/v1")
                            add("USB Local" to "http://127.0.0.1:8000/api/v1")
                            add("Emulator" to "http://10.0.2.2:8000/api/v1")
                            if (BuildConfig.LAN_API_BASE_URL.isNotBlank()) {
                                add("Wi-Fi LAN" to BuildConfig.LAN_API_BASE_URL)
                            }
                        }
                        presets.forEach { (label, url) ->
                            AssistChip(
                                onClick = { urlDraft = url },
                                label = { Text(label, fontSize = 11.sp) },
                            )
                        }
                    }
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        vm.updateApiBaseUrl(urlDraft)
                        showDebugServerDialog = false
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) { Text("Connect") }
            },
            dismissButton = {
                TextButton(onClick = { showDebugServerDialog = false }) { Text("Close") }
            },
        )
    }
}

@Preview(name = "Reviews Scoreboard Dark", showBackground = true, backgroundColor = 0xFF0A0D11)
@Composable
fun DevFolioReviewsDarkPreview() {
    DevFolioTheme(darkTheme = true, presetId = "autonomous-emerald") {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            RatingDistributionCard(
                summary = CustomerReviewSummaryDto(
                    totalReviews = 6,
                    verifiedCount = 6,
                    averageRating = 4.8,
                    recommendRate = 100,
                    subRatings = ReviewSubRatingsDto(5.0, 5.0, 4.7),
                    distribution = mapOf("5" to 5, "4" to 1, "3" to 0, "2" to 0, "1" to 0),
                ),
            )
            ReviewCardItem(
                review = CustomerReviewDto(
                    publicId = "preview-1",
                    reviewerName = "Daniel Lindqvist",
                    reviewerInitials = "DL",
                    reviewerRole = "VP of Engineering",
                    reviewerCompany = "NordicPay Systems",
                    serviceCategoryLabel = "System Architecture",
                    outcomeHighlight = "p99 latency cut 68% · Zero downtime cutover",
                    rating = 5,
                    headline = "Rare principal-level discipline from schema design through production cutover",
                    body = "Every PR arrived with PHPStan Level 7 passing, idempotency tests, and crystal-clear runbooks.",
                    isVerified = true,
                    verificationLabel = "Verified Client",
                    helpfulCount = 19,
                ),
            )
        }
    }
}

@Preview(name = "Reviews Scoreboard Light", showBackground = true, backgroundColor = 0xFFF8F7F4)
@Composable
fun DevFolioReviewsLightPreview() {
    DevFolioTheme(darkTheme = false, presetId = "autonomous-emerald") {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            RatingDistributionCard(
                summary = CustomerReviewSummaryDto(
                    totalReviews = 6,
                    verifiedCount = 6,
                    averageRating = 4.8,
                    recommendRate = 100,
                    subRatings = ReviewSubRatingsDto(5.0, 5.0, 4.7),
                    distribution = mapOf("5" to 5, "4" to 1, "3" to 0, "2" to 0, "1" to 0),
                ),
            )
        }
    }
}
