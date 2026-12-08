package com.shamimstack.devfolio

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.animation.Crossfade
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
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
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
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
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()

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
            val view = LocalView.current
            SideEffect {
                val controller = WindowCompat.getInsetsController(window, view)
                controller.isAppearanceLightStatusBars = !state.darkTheme
                controller.isAppearanceLightNavigationBars = !state.darkTheme
            }

            DevFolioTheme(darkTheme = state.darkTheme, presetId = state.themePreset) {
                DevFolioAppShell(state = state, vm = vm)
            }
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
    val snackbarHostState = remember { SnackbarHostState() }
    val drawerState = rememberDrawerState(initialValue = DrawerValue.Closed)
    val scope = rememberCoroutineScope()
    var showDebugServerDialog by remember { mutableStateOf(false) }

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
                            add("USB" to "http://127.0.0.1:8000/api/v1")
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
