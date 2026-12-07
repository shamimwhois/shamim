package com.shamimstack.devfolio.ui.screens

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.OrderDetailResponseDto
import com.shamimstack.devfolio.core.model.ProductDetailResponseDto
import com.shamimstack.devfolio.core.model.ProductDto
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

private val CRYPTO_LABELS = mapOf(
    "usdttrc20" to "USDT TRC20",
    "usdterc20" to "USDT ERC20",
    "usdtbsc" to "USDT BEP20",
    "usdcsol" to "USDC SOL",
    "btc" to "BTC",
    "eth" to "ETH",
    "sol" to "SOL",
    "ton" to "TON",
    "ltc" to "LTC",
)

@Composable
fun MarketplaceScreen(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current
    var search by remember { mutableStateOf("") }
    var pricing by remember { mutableStateOf("") }

    LaunchedEffect(state.checkoutRedirectUrl) {
        val url = state.checkoutRedirectUrl
        if (!url.isNullOrBlank()) {
            val launched = openSecureCustomTab(context, url)
            if (!launched) vm.showToast("Blocked unsafe checkout redirect URL.")
            vm.clearCheckoutRedirect()
        }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        item {
            Text("DIGITAL MARKETPLACE", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
            Text("Laravel Packages & Kits", style = MaterialTheme.typography.headlineMedium, color = p.textPrimary)
            Spacer(Modifier.height(10.dp))
            OutlinedTextField(
                value = search,
                onValueChange = {
                    search = it
                    vm.loadProducts(query = it, pricing = pricing)
                },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                placeholder = { Text("Search packages, SDKs...") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(12.dp),
            )
            Spacer(Modifier.height(8.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("" to "All", "free" to "Free ($0)", "paid" to "Commercial").forEach { (key, label) ->
                    FilterChip(
                        selected = pricing == key,
                        onClick = {
                            pricing = key
                            vm.loadProducts(query = search, pricing = key)
                        },
                        label = { Text(label, fontSize = 12.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                            labelColor = p.textSecondary,
                        ),
                        border = FilterChipDefaults.filterChipBorder(
                            enabled = true,
                            selected = pricing == key,
                            borderColor = p.borderHairline,
                            selectedBorderColor = p.accentBorder,
                        ),
                    )
                }
            }
        }

        if (state.productsLoading && state.products.isEmpty()) {
            item { LoadingBlock("Loading storefront packages...") }
        } else if (state.productsError != null && state.products.isEmpty()) {
            item { ErrorBanner(state.productsError, onRetry = { vm.loadProducts(search, pricing) }) }
        } else {
            items(state.products, key = { "prod_${it.id}" }) { product ->
                ProductListCard(
                    product = product,
                    onInspect = { vm.openProductDetail(product.slug) },
                )
            }
        }

        item { Spacer(Modifier.height(24.dp)) }
    }

    state.activeProductDetail?.let { detail ->
        ProductDetailSheet(
            detail = detail,
            busy = state.busyAction,
            onDismiss = { vm.closeProductDetail() },
            onQuickOrder = { flow -> vm.createQuickOrder(detail.product, flow) },
        )
    }

    state.activeOrderDetail?.let { orderDetail ->
        CheckoutOrderSheet(
            detail = orderDetail,
            busy = state.busyAction,
            onDismiss = { vm.closeOrderCheckout() },
            onPay = { driver, phone, ref, sender, coin ->
                vm.payOrder(orderDetail.order.orderNumber, driver, phone, ref, sender, coin)
            },
        )
    }
}

@Composable
private fun ProductListCard(product: ProductDto, onInspect: () -> Unit) {
    val p = LocalDevFolioPalette.current
    DevFolioCard(modifier = Modifier.clickable { onInspect() }) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
        ) {
            StatusPill(
                text = product.category?.name ?: "Package",
                tone = if (product.isFree) PillTone.Accent else PillTone.Neutral,
            )
            Text(
                text = product.formattedPrice,
                fontFamily = FontFamily.Monospace,
                fontWeight = FontWeight.ExtraBold,
                fontSize = 16.sp,
                color = p.textPrimary,
            )
        }
        Spacer(Modifier.height(8.dp))
        Text(text = product.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
        Spacer(Modifier.height(4.dp))
        Text(text = product.tagline, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
        Spacer(Modifier.height(10.dp))
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
        ) {
            Text(
                text = "v${product.version} · ${product.licenseLabel}",
                style = MaterialTheme.typography.labelSmall,
                color = p.textMuted,
            )
            StatusPill(
                text = if (product.owned) "Owned" else "Inspect →",
                tone = PillTone.Accent,
            )
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun ProductDetailSheet(
    detail: ProductDetailResponseDto,
    busy: Boolean,
    onDismiss: () -> Unit,
    onQuickOrder: (String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val product = detail.product
    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        LazyColumn(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp),
            contentPadding = PaddingValues(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    StatusPill("v${product.version}", PillTone.Neutral)
                    StatusPill(product.licenseLabel, PillTone.Accent)
                }
                Spacer(Modifier.height(8.dp))
                Text(product.name, style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
                Spacer(Modifier.height(4.dp))
                Text(product.tagline, style = MaterialTheme.typography.bodyMedium, color = p.textSecondary)
                Spacer(Modifier.height(10.dp))
                Text(
                    text = product.formattedPrice,
                    fontFamily = FontFamily.Monospace,
                    fontWeight = FontWeight.ExtraBold,
                    fontSize = 26.sp,
                    color = p.accentInk,
                )
            }

            if (product.features.isNotEmpty()) {
                item {
                    DevFolioCard {
                        Text("INCLUDED CAPABILITIES", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        Spacer(Modifier.height(8.dp))
                        product.features.forEach { feat ->
                            Text("✓ $feat", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                            Spacer(Modifier.height(4.dp))
                        }
                    }
                }
            }

            if (detail.reviews.isNotEmpty()) {
                item {
                    Text(
                        text = "VERIFIED PACKAGE REVIEWS (${detail.reviewsSummary.totalReviews})",
                        style = MaterialTheme.typography.labelSmall,
                        color = p.accentInk,
                    )
                }
                items(detail.reviews.take(3)) { rev ->
                    ReviewCardItem(review = rev)
                }
            }

            item {
                if (product.owned) {
                    StatusPill("Active License Owned — See Account → My Orders", PillTone.Accent)
                } else if (product.isFree) {
                    Button(
                        onClick = { onQuickOrder("free") },
                        enabled = !busy,
                        modifier = Modifier.fillMaxWidth(),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Text(if (busy) "Claiming..." else "Claim Free License ($0)", fontWeight = FontWeight.Bold)
                    }
                } else {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(
                            onClick = { onQuickOrder("direct") },
                            enabled = !busy,
                            modifier = Modifier.weight(1f),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            Text("Buy Now", fontWeight = FontWeight.Bold)
                        }
                        OutlinedButton(
                            onClick = { onQuickOrder("pay_later") },
                            enabled = !busy,
                            modifier = Modifier.weight(1f),
                        ) {
                            Text("Pay Later Invoice", color = p.textPrimary)
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CheckoutOrderSheet(
    detail: OrderDetailResponseDto,
    busy: Boolean,
    onDismiss: () -> Unit,
    onPay: (driver: String, phone: String?, manualRef: String?, manualSender: String?, cryptoCoin: String?) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val order = detail.order
    val gateways = detail.availableGateways
    var selectedDriver by remember(gateways) { mutableStateOf(gateways.firstOrNull()?.driver.orEmpty()) }
    var phone by remember { mutableStateOf("") }
    var manualRef by remember { mutableStateOf("") }
    var manualSender by remember { mutableStateOf("") }
    var cryptoCoin by remember { mutableStateOf("") }

    val activeGateway = gateways.firstOrNull { it.driver == selectedDriver }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        LazyColumn(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp),
            contentPadding = PaddingValues(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column {
                        Text("CHECKOUT & PAYMENT", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                        Text(order.orderNumber, fontFamily = FontFamily.Monospace, fontWeight = FontWeight.Bold, fontSize = 18.sp, color = p.textPrimary)
                    }
                    Text(order.formattedTotal, fontFamily = FontFamily.Monospace, fontWeight = FontWeight.ExtraBold, fontSize = 20.sp, color = p.accentInk)
                }
            }

            if (order.isPaid) {
                item {
                    DevFolioCard(accentBorder = true) {
                        Text("Payment Settled ✓", style = MaterialTheme.typography.titleMedium, color = p.accentInk)
                        Text("Your license keys are active in Account → My Orders.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            } else if (gateways.isEmpty()) {
                item {
                    DevFolioCard {
                        Text("No Live Payment Gateways Enabled", style = MaterialTheme.typography.titleMedium, color = p.amberInk)
                        Spacer(Modifier.height(4.dp))
                        Text(
                            "Zero-simulation policy: Invoice ${order.invoiceNumber} is saved. Pay once Admin enables Stripe, Binance Pay, Crypto Multi-Chain, SSLCommerz, bKash, Nagad, or Manual transfer.",
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textSecondary,
                        )
                    }
                }
            } else {
                items(gateways, key = { "gw_${it.driver}" }) { gw ->
                    val selected = gw.driver == selectedDriver
                    Surface(
                        modifier = Modifier.fillMaxWidth().clickable { selectedDriver = gw.driver },
                        shape = RoundedCornerShape(12.dp),
                        color = if (selected) p.accentSoft else p.subtle,
                        border = BorderStroke(1.dp, if (selected) p.accent else p.borderHairline),
                    ) {
                        Row(
                            modifier = Modifier.padding(12.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(10.dp),
                        ) {
                            RadioButton(selected = selected, onClick = { selectedDriver = gw.driver })
                            Column(modifier = Modifier.weight(1f)) {
                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                ) {
                                    Text(gw.displayName, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                                    StatusPill(gw.mode, if (gw.mode == "live") PillTone.Accent else PillTone.Amber)
                                }
                                gw.description?.let {
                                    Spacer(Modifier.height(2.dp))
                                    Text(it, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                                }
                            }
                        }
                    }
                }

                if (activeGateway?.driver == "binance") {
                    item {
                        DevFolioCard(accentBorder = true) {
                            Text("Binance Pay · 0% Pay Fee", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                            Text(
                                "Supported assets: ${activeGateway.supportedAssets ?: "USDT, USDC, BNB, BTC, ETH"}",
                                style = MaterialTheme.typography.bodySmall,
                                color = p.textSecondary,
                            )
                        }
                    }
                }

                if (activeGateway?.driver == "crypto") {
                    item {
                        val coins = activeGateway.acceptedCoins.ifEmpty { listOf("usdttrc20", "usdterc20", "btc", "eth", "sol") }
                        DevFolioCard {
                            Text("SELECT COIN / NETWORK (OPTIONAL)", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                            Spacer(Modifier.height(8.dp))
                            Row(
                                modifier = Modifier.horizontalScroll(rememberScrollState()),
                                horizontalArrangement = Arrangement.spacedBy(6.dp),
                            ) {
                                FilterChip(
                                    selected = cryptoCoin.isEmpty(),
                                    onClick = { cryptoCoin = "" },
                                    label = { Text("Any Coin", fontSize = 11.sp) },
                                )
                                coins.forEach { c ->
                                    FilterChip(
                                        selected = cryptoCoin == c,
                                        onClick = { cryptoCoin = c },
                                        label = { Text(CRYPTO_LABELS[c] ?: c.uppercase(), fontSize = 11.sp) },
                                    )
                                }
                            }
                        }
                    }
                }

                if (activeGateway?.driver == "sslcommerz") {
                    item {
                        OutlinedTextField(
                            value = phone,
                            onValueChange = { phone = it },
                            label = { Text("Customer Phone (Required by SSLCommerz) *") },
                            placeholder = { Text("+88017XXXXXXXX") },
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth(),
                        )
                    }
                }

                if (activeGateway?.requiresManualReference == true) {
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            activeGateway.instructions?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = p.textSecondary) }
                            OutlinedTextField(value = manualRef, onValueChange = { manualRef = it }, label = { Text("Transaction Reference / TrxID *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                            OutlinedTextField(value = manualSender, onValueChange = { manualSender = it }, label = { Text("Sender Account / Phone *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                        }
                    }
                }

                item {
                    Button(
                        onClick = {
                            onPay(
                                selectedDriver,
                                phone.ifBlank { null },
                                manualRef.ifBlank { null },
                                manualSender.ifBlank { null },
                                if (selectedDriver == "crypto") cryptoCoin.ifBlank { null } else null,
                            )
                        },
                        enabled = !busy && selectedDriver.isNotBlank(),
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Text(
                            if (busy) "Initiating..." else "Pay ${order.formattedTotal} via ${activeGateway?.displayName ?: selectedDriver}",
                            fontWeight = FontWeight.Bold,
                        )
                    }
                }
            }
        }
    }
}
