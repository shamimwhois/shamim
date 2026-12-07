package com.shamimstack.devfolio

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.*
import androidx.compose.ui.platform.LocalView
import androidx.core.view.WindowCompat
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.Article
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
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
import com.shamimstack.devfolio.ui.components.PillTone
import com.shamimstack.devfolio.ui.components.RatingDistributionCard
import com.shamimstack.devfolio.ui.components.ReviewCardItem
import com.shamimstack.devfolio.ui.components.StatusPill
import com.shamimstack.devfolio.ui.screens.*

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

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DevFolioAppShell(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val snackbarHostState = remember { SnackbarHostState() }

    LaunchedEffect(state.toastMessage) {
        val msg = state.toastMessage
        if (!msg.isNullOrBlank()) {
            snackbarHostState.showSnackbar(msg, duration = SnackbarDuration.Short)
            vm.clearToast()
        }
    }

    Scaffold(
        containerColor = p.canvas,
        snackbarHost = { SnackbarHost(snackbarHostState) },
        topBar = {
            TopAppBar(
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = p.surface,
                    titleContentColor = p.textPrimary,
                ),
                title = {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text(
                            text = ">_ shamim",
                            fontFamily = FontFamily.Monospace,
                            fontWeight = FontWeight.ExtraBold,
                            fontSize = 16.sp,
                            color = p.textPrimary,
                        )
                        val activeUser = state.user
                        if (activeUser != null) {
                            StatusPill(
                                text = activeUser.displayRoleLabel,
                                tone = when {
                                    activeUser.isAdmin -> PillTone.Accent
                                    activeUser.isSeller -> PillTone.Amber
                                    else -> PillTone.Neutral
                                },
                            )
                        } else {
                            StatusPill("v${state.serverVersion}", PillTone.Accent)
                        }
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
                },
            )
        },
        bottomBar = {
            NavigationBar(
                containerColor = p.surface,
                tonalElevation = 0.dp,
            ) {
                AppTab.entries.forEach { tab ->
                    val currentUser = state.user
                    val tabLabel = if (tab == AppTab.Workspace && currentUser != null) {
                        when {
                            currentUser.isAdmin -> "Admin"
                            currentUser.isSeller -> "Seller"
                            else -> "Client"
                        }
                    } else {
                        tab.label
                    }
                    val icon = when (tab) {
                        AppTab.Portfolio -> Icons.Rounded.VerifiedUser
                        AppTab.Marketplace -> Icons.Rounded.ShoppingBag
                        AppTab.AiBrain -> Icons.Rounded.Psychology
                        AppTab.Blog -> Icons.AutoMirrored.Rounded.Article
                        AppTab.Workspace -> when {
                            currentUser?.isAdmin == true -> Icons.Rounded.AdminPanelSettings
                            currentUser?.isSeller == true -> Icons.Rounded.Storefront
                            currentUser != null -> Icons.Rounded.PersonPin
                            else -> Icons.Rounded.AccountCircle
                        }
                    }
                    NavigationBarItem(
                        selected = state.activeTab == tab,
                        onClick = { vm.selectTab(tab) },
                        icon = { Icon(icon, contentDescription = tabLabel) },
                        label = { Text(tabLabel, fontSize = 10.sp, maxLines = 1) },
                        colors = NavigationBarItemDefaults.colors(
                            selectedIconColor = p.accentFg,
                            selectedTextColor = p.accentInk,
                            indicatorColor = p.accent,
                            unselectedIconColor = p.textMuted,
                            unselectedTextColor = p.textMuted,
                        ),
                    )
                }
            }
        },
    ) { innerPadding ->
        Box(modifier = Modifier.fillMaxSize().padding(innerPadding)) {
            when (state.activeTab) {
                AppTab.Portfolio -> PortfolioScreen(state = state, vm = vm)
                AppTab.Marketplace -> MarketplaceScreen(state = state, vm = vm)
                AppTab.AiBrain -> AiBrainScreen(state = state, vm = vm)
                AppTab.Blog -> BlogScreen(state = state, vm = vm)
                AppTab.Workspace -> WorkspaceScreen(state = state, vm = vm)
            }
        }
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
