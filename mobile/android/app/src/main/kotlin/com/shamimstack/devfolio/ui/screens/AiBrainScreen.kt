package com.shamimstack.devfolio.ui.screens

import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ArrowForward
import androidx.compose.material.icons.automirrored.rounded.Login
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.text.withStyle
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.AiMessageDto
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AiBrainScreen(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current
    val listState = rememberLazyListState()

    var inputText by remember { mutableStateOf("") }
    var showHandoffSheet by remember { mutableStateOf(false) }
    var csatExpanded by remember { mutableStateOf(false) }
    var csatRating by remember { mutableIntStateOf(5) }
    var csatComment by remember { mutableStateOf("") }

    // Native Android Document Picker (SAF) for Private Client Specs
    val docPicker = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) {
            try {
                val resolver = context.contentResolver
                val mime = resolver.getType(uri) ?: "application/octet-stream"
                var fileName = "project_spec.pdf"
                resolver.query(uri, null, null, null, null)?.use { cursor ->
                    val nameIdx = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME)
                    if (cursor.moveToFirst() && nameIdx >= 0) {
                        fileName = cursor.getString(nameIdx) ?: fileName
                    }
                }
                val bytes = resolver.openInputStream(uri)?.use { it.readBytes() }
                if (bytes != null && bytes.isNotEmpty()) {
                    vm.uploadAssistantDoc(fileName, mime, bytes)
                } else {
                    vm.showToast("Selected document is empty.")
                }
            } catch (e: Throwable) {
                vm.showToast("Could not read file: ${e.message}")
            }
        }
    }

    LaunchedEffect(state.aiMessages.size) {
        if (state.aiMessages.isNotEmpty()) {
            listState.animateScrollToItem(state.aiMessages.lastIndex)
        }
    }

    val conv = state.aiConversation
    val isBn = state.aiLocale == "bn"
    val isLiveHuman = conv?.status == "human_handoff"
    val isSignedIn = state.user != null
    val hasCustomerInfo = conv != null && (
        conv.isAuthenticatedMember || conv.customerInfoCompleted || (!conv.visitorName.isNullOrBlank() && !conv.visitorEmail.isNullOrBlank())
    )
    // Signed-in users skip the pre-chat form automatically and chat straight away
    val showCustomerOnboarding = !state.aiLoading && (
        state.aiEditingCustomerInfo || (!isSignedIn && (conv == null || !hasCustomerInfo))
    )

    LaunchedEffect(isSignedIn, conv?.publicId) {
        if (isSignedIn && (conv == null || !conv.isAuthenticatedMember) && !state.aiLoading) {
            vm.restoreAssistantSessionIfAny()
        }
    }

    var custName by remember(state.aiCustomerInfo.name, state.user?.name, conv?.visitorName) {
        mutableStateOf(
            conv?.visitorName?.takeIf { it.isNotBlank() }
                ?: state.aiCustomerInfo.name.takeIf { it.isNotBlank() }
                ?: state.user?.name.orEmpty(),
        )
    }
    var custEmail by remember(state.aiCustomerInfo.email, state.user?.email, conv?.visitorEmail) {
        mutableStateOf(
            conv?.visitorEmail?.takeIf { it.isNotBlank() }
                ?: state.aiCustomerInfo.email.takeIf { it.isNotBlank() }
                ?: state.user?.email.orEmpty(),
        )
    }
    var custPhone by remember(state.aiCustomerInfo.phone, conv?.clientPhone) {
        mutableStateOf(conv?.clientPhone?.takeIf { it.isNotBlank() } ?: state.aiCustomerInfo.phone)
    }
    var custCompany by remember(state.aiCustomerInfo.company, conv?.visitorCompany) {
        mutableStateOf(conv?.visitorCompany?.takeIf { it.isNotBlank() } ?: state.aiCustomerInfo.company)
    }
    var custTopic by remember(state.aiCustomerInfo.topic, conv?.projectType) {
        mutableStateOf(conv?.projectType?.takeIf { it.isNotBlank() } ?: state.aiCustomerInfo.topic.ifBlank { "consulting" })
    }

    Column(modifier = Modifier.fillMaxSize()) {
        // AI Brain Header Strip
        Surface(
            color = p.surface,
            border = BorderStroke(1.dp, p.borderHairline),
        ) {
            Column(modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp)) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.SpaceBetween,
                ) {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Icon(Icons.Rounded.Psychology, contentDescription = null, tint = p.accent, modifier = Modifier.size(22.dp))
                        Column {
                            Text(
                                text = if (isLiveHuman) "Live Telegram Support" else "AI Brain & Support",
                                style = MaterialTheme.typography.titleMedium,
                                color = p.textPrimary,
                            )
                            Text(
                                text = if (conv != null && hasCustomerInfo) {
                                    "Ref ${conv.shortRef} · ${conv.attachments.size}/5 docs"
                                } else if (isSignedIn) {
                                    if (isBn) "লগইন অ্যাকাউন্ট দিয়ে যুক্ত হচ্ছে..." else "Connecting verified account..."
                                } else if (isBn) {
                                    "শুরু করার আগে আপনার তথ্য দিন"
                                } else {
                                    "Quick customer intro before chat"
                                },
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                        FilterChip(
                            selected = !isBn,
                            onClick = { vm.setAiLocale("en") },
                            label = { Text("EN", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = p.accentSoft,
                                selectedLabelColor = p.accentInk,
                                labelColor = p.textSecondary,
                            ),
                            border = FilterChipDefaults.filterChipBorder(
                                enabled = true,
                                selected = !isBn,
                                borderColor = p.borderHairline,
                                selectedBorderColor = p.accentBorder,
                            ),
                        )
                        FilterChip(
                            selected = isBn,
                            onClick = { vm.setAiLocale("bn") },
                            label = { Text("বাংলা", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = p.accentSoft,
                                selectedLabelColor = p.accentInk,
                                labelColor = p.textSecondary,
                            ),
                            border = FilterChipDefaults.filterChipBorder(
                                enabled = true,
                                selected = isBn,
                                borderColor = p.borderHairline,
                                selectedBorderColor = p.accentBorder,
                            ),
                        )
                        if (conv != null) {
                            IconButton(onClick = { vm.resetAssistantThread() }, modifier = Modifier.size(34.dp)) {
                                Icon(Icons.Rounded.Refresh, contentDescription = "New Chat", tint = p.textSecondary, modifier = Modifier.size(18.dp))
                            }
                        }
                    }
                }

                // Active Customer Identity Strip (with 1-tap Edit Info)
                if (!showCustomerOnboarding && conv != null && hasCustomerInfo) {
                    Spacer(Modifier.height(8.dp))
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(10.dp))
                            .background(p.subtle)
                            .border(1.dp, p.borderHairline, RoundedCornerShape(10.dp))
                            .padding(horizontal = 10.dp, vertical = 6.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.SpaceBetween,
                    ) {
                        Row(
                            modifier = Modifier.weight(1f),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.spacedBy(6.dp),
                        ) {
                            Icon(Icons.Rounded.Person, contentDescription = null, tint = p.accent, modifier = Modifier.size(14.dp))
                            if (conv.isAuthenticatedMember || isSignedIn) {
                                StatusPill(if (isBn) "মেম্বার" else "Member", PillTone.Accent)
                            }
                            Text(
                                text = listOfNotNull(
                                    conv.visitorName?.takeIf { it.isNotBlank() } ?: state.user?.name,
                                    conv.visitorEmail?.takeIf { it.isNotBlank() } ?: state.user?.email,
                                ).joinToString(" · "),
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textPrimary,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                            )
                        }
                        TextButton(
                            onClick = { vm.setAiEditingCustomerInfo(true) },
                            contentPadding = PaddingValues(horizontal = 8.dp, vertical = 0.dp),
                            modifier = Modifier.height(26.dp),
                        ) {
                            Icon(Icons.Rounded.Edit, contentDescription = null, tint = p.accentInk, modifier = Modifier.size(12.dp))
                            Spacer(Modifier.width(4.dp))
                            Text(
                                text = if (isBn) "এডিট" else "Edit",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.accentInk,
                            )
                        }
                    }
                }

                // Live Dynamic USD/BDT Pricing Pill if Ready
                val pricing = conv?.pricingEstimate
                if (!showCustomerOnboarding && pricing?.ready == true && !pricing.formattedUsd.isNullOrBlank()) {
                    Spacer(Modifier.height(8.dp))
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(10.dp))
                            .background(p.accentSoft)
                            .border(1.dp, p.accentBorder, RoundedCornerShape(10.dp))
                            .padding(horizontal = 12.dp, vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.SpaceBetween,
                    ) {
                        Column {
                            Text("DYNAMIC ESTIMATE", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                            Text(
                                "${pricing.formattedUsd} (${pricing.formattedBdt.orEmpty()})",
                                style = MaterialTheme.typography.labelMedium,
                                color = p.textPrimary,
                            )
                        }
                        pricing.formattedTimeline?.let { StatusPill(it, PillTone.Accent) }
                    }
                }
            }
        }

        // First-Time Customer Information Gate (or Edit Customer Info)
        if (showCustomerOnboarding) {
            Column(
                modifier = Modifier
                    .weight(1f)
                    .fillMaxWidth()
                    .verticalScroll(rememberScrollState())
                    .padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                if (!state.aiError.isNullOrBlank()) {
                    ErrorBanner(message = state.aiError, onRetry = {})
                }

                DevFolioCard(accentBorder = true, accentWash = true) {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(12.dp),
                    ) {
                        Box(
                            modifier = Modifier
                                .size(44.dp)
                                .clip(RoundedCornerShape(13.dp))
                                .background(p.accentSoft)
                                .border(1.dp, p.accentBorder, RoundedCornerShape(13.dp)),
                            contentAlignment = Alignment.Center,
                        ) {
                            Icon(Icons.Rounded.Badge, contentDescription = null, tint = p.accentInk, modifier = Modifier.size(22.dp))
                        }
                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = if (state.aiEditingCustomerInfo && conv != null) {
                                    if (isBn) "আপনার তথ্য আপডেট করুন" else "Update Your Details"
                                } else {
                                    if (isBn) "শুরু করার আগে আপনার তথ্য দিন" else "Tell us about you first"
                                },
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.Bold,
                                color = p.textPrimary,
                            )
                            Text(
                                text = if (isBn) {
                                    "নাম ও যোগাযোগের তথ্য দিলে AI Brain ও শামীম আপনাকে সঠিকভাবে গাইড ও ফলো-আপ করতে পারবেন।"
                                } else {
                                    "Share your details once so AI Brain & Shamim can personalize your guidance and follow-up."
                                },
                                style = MaterialTheme.typography.bodySmall,
                                color = p.textSecondary,
                            )
                        }
                    }

                    Spacer(Modifier.height(14.dp))

                    OutlinedTextField(
                        value = custName,
                        onValueChange = { custName = it },
                        label = { Text(if (isBn) "আপনার নাম *" else "Full Name *") },
                        placeholder = { Text(if (isBn) "যেমন: রাহাত হোসেন" else "e.g. Rahat Hossain") },
                        leadingIcon = { Icon(Icons.Rounded.Person, contentDescription = null, modifier = Modifier.size(18.dp)) },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                    )
                    Spacer(Modifier.height(10.dp))
                    OutlinedTextField(
                        value = custEmail,
                        onValueChange = { custEmail = it },
                        label = { Text(if (isBn) "ইমেইল ঠিকানা *" else "Email Address *") },
                        placeholder = { Text("name@company.com") },
                        leadingIcon = { Icon(Icons.Rounded.Email, contentDescription = null, modifier = Modifier.size(18.dp)) },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                    )
                    Spacer(Modifier.height(10.dp))
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        OutlinedTextField(
                            value = custPhone,
                            onValueChange = { custPhone = it },
                            label = {
                                Text(
                                    text = if (isBn) "ফোন" else "Phone",
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis,
                                )
                            },
                            placeholder = { Text("+88017...", maxLines = 1) },
                            leadingIcon = { Icon(Icons.Rounded.Phone, contentDescription = null, modifier = Modifier.size(16.dp)) },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                            singleLine = true,
                            modifier = Modifier.weight(1f),
                            shape = RoundedCornerShape(12.dp),
                        )
                        OutlinedTextField(
                            value = custCompany,
                            onValueChange = { custCompany = it },
                            label = {
                                Text(
                                    text = if (isBn) "কোম্পানি" else "Company",
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis,
                                )
                            },
                            placeholder = { Text(if (isBn) "ঐচ্ছিক" else "Optional", maxLines = 1) },
                            leadingIcon = { Icon(Icons.Rounded.Business, contentDescription = null, modifier = Modifier.size(16.dp)) },
                            singleLine = true,
                            modifier = Modifier.weight(1f),
                            shape = RoundedCornerShape(12.dp),
                        )
                    }

                    Spacer(Modifier.height(14.dp))
                    Text(
                        text = if (isBn) "কী বিষয়ে সাহায্য দরকার?" else "HOW CAN WE HELP TODAY?",
                        style = MaterialTheme.typography.labelSmall,
                        color = p.textMuted,
                    )
                    Spacer(Modifier.height(6.dp))
                    val topics = listOf(
                        Triple("consulting", "Plan Project", "প্রজেক্ট প্ল্যান"),
                        Triple("support", "Client Support", "কাস্টমার সাপোর্ট"),
                        Triple("hiring", "Hiring / Role", "হায়ারিং / রোল"),
                        Triple("general", "General Chat", "সাধারণ প্রশ্ন"),
                    )
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        topics.chunked(2).forEach { pair ->
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(8.dp),
                            ) {
                                pair.forEach { (key, enLabel, bnLabel) ->
                                    val selected = custTopic == key
                                    FilterChip(
                                        selected = selected,
                                        onClick = { custTopic = key },
                                        modifier = Modifier.weight(1f),
                                        label = {
                                            Text(
                                                text = if (isBn) bnLabel else enLabel,
                                                fontSize = 12.sp,
                                                maxLines = 1,
                                                overflow = TextOverflow.Ellipsis,
                                            )
                                        },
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

                    Spacer(Modifier.height(16.dp))
                    val canSubmitInfo = !state.aiLoading && custName.trim().length >= 2 && custEmail.trim().contains("@")
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        if (state.aiEditingCustomerInfo && conv != null && hasCustomerInfo) {
                            OutlinedButton(
                                onClick = { vm.setAiEditingCustomerInfo(false) },
                                modifier = Modifier.height(48.dp),
                                shape = RoundedCornerShape(12.dp),
                                border = BorderStroke(1.dp, p.borderStrong),
                            ) {
                                Text(if (isBn) "বাতিল" else "Cancel", color = p.textPrimary)
                            }
                        }
                        Button(
                            onClick = {
                                vm.startOrUpdateAssistantWithCustomerInfo(
                                    name = custName,
                                    email = custEmail,
                                    phone = custPhone,
                                    company = custCompany,
                                    topic = custTopic,
                                    locale = state.aiLocale,
                                )
                            },
                            enabled = canSubmitInfo,
                            modifier = Modifier.weight(1f).height(48.dp),
                            shape = RoundedCornerShape(12.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            if (state.aiLoading) {
                                CircularProgressIndicator(modifier = Modifier.size(18.dp), strokeWidth = 2.dp, color = p.accentFg)
                            } else {
                                Text(
                                    text = if (state.aiEditingCustomerInfo && conv != null) {
                                        if (isBn) "তথ্য সেভ করুন" else "Save Details"
                                    } else {
                                        if (isBn) "চ্যাট শুরু করুন" else "Start Chat"
                                    },
                                    fontWeight = FontWeight.Bold,
                                )
                                Spacer(Modifier.width(6.dp))
                                Icon(Icons.AutoMirrored.Rounded.ArrowForward, contentDescription = null, modifier = Modifier.size(16.dp))
                            }
                        }
                    }

                    Spacer(Modifier.height(10.dp))
                    if (!isSignedIn && !state.aiEditingCustomerInfo) {
                        TextButton(
                            onClick = { vm.openAuthScreen(false) },
                            modifier = Modifier.fillMaxWidth(),
                        ) {
                            Icon(Icons.AutoMirrored.Rounded.Login, contentDescription = null, tint = p.accentInk, modifier = Modifier.size(15.dp))
                            Spacer(Modifier.width(6.dp))
                            Text(
                                text = if (isBn) "অ্যাকাউন্ট আছে? লগইন করে সরাসরি চ্যাট করুন" else "Already have an account? Sign in to skip",
                                style = MaterialTheme.typography.labelMedium,
                                color = p.accentInk,
                            )
                        }
                    }
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.Center,
                    ) {
                        Icon(Icons.Rounded.VerifiedUser, contentDescription = null, tint = p.accent, modifier = Modifier.size(14.dp))
                        Spacer(Modifier.width(6.dp))
                        Text(
                            text = if (isBn) {
                                "আপনার তথ্য নিরাপদ এবং শুধুমাত্র সাপোর্টের জন্য ব্যবহৃত হয়।"
                            } else {
                                "Private & encrypted — used only for your consultation."
                            },
                            style = MaterialTheme.typography.labelSmall,
                            color = p.textMuted,
                        )
                    }
                }
            }
        } else {
            // Chat Stream
            if ((state.aiLoading || (isSignedIn && conv == null)) && state.aiMessages.isEmpty()) {
            Box(modifier = Modifier.weight(1f), contentAlignment = Alignment.Center) {
                LoadingBlock(if (isSignedIn) "Starting verified member chat..." else "Booting AI Brain session...")
            }
        } else if (state.aiError != null && state.aiMessages.isEmpty()) {
            Box(modifier = Modifier.weight(1f).padding(16.dp), contentAlignment = Alignment.Center) {
                ErrorBanner(
                    message = state.aiError,
                    onRetry = { vm.bootAssistant(forceNew = true) },
                )
            }
        } else {
            LazyColumn(
                state = listState,
                modifier = Modifier.weight(1f).fillMaxWidth(),
                contentPadding = PaddingValues(16.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                items(state.aiMessages, key = { "msg_${it.id}" }) { msg ->
                    ChatBubble(
                        msg = msg,
                        onFeedback = { fb -> vm.sendAssistantFeedback(msg.id, fb) },
                    )
                }

                // Quick Launchers on fresh thread
                if (state.aiMessages.size <= 1) {
                    item {
                        val prompts = if (isBn) {
                            listOf(
                                "আমার ব্যবসার জন্য কোন প্রজেক্টটা সবচেয়ে ভালো হবে? একটু গাইড করবেন প্লিজ?",
                                "আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই আর প্রজেক্টের বাজেট কেমন হয় জানতে চাই।",
                                "আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই।",
                            )
                        } else {
                            listOf(
                                "I want to plan a project for my business — could you guide me step by step?",
                                "I’d like to see available marketplace packages and supported payment gateways.",
                                "I’d love to speak directly with Shamim on Telegram.",
                            )
                        }
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text(
                                text = if (isBn) "কীভাবে শুরু করতে চান?" else "HOW WOULD YOU LIKE TO START?",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                            prompts.forEach { prompt ->
                                OutlinedButton(
                                    onClick = { vm.sendAssistantMessage(prompt) },
                                    modifier = Modifier.fillMaxWidth(),
                                    shape = RoundedCornerShape(12.dp),
                                    border = BorderStroke(1.dp, p.borderHairline),
                                ) {
                                    Text(prompt, color = p.textPrimary, fontSize = 12.sp, modifier = Modifier.fillMaxWidth())
                                }
                            }
                        }
                    }
                }

                // Follow-up Suggested Customer Reply Chips (full-width readable pills, zero clipping)
                if (state.aiSuggestions.isNotEmpty() && !isLiveHuman) {
                    item {
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            Text(
                                text = if (isBn) "দ্রুত উত্তর বেছে নিন" else "SUGGESTED REPLIES",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                            state.aiSuggestions.forEach { sug ->
                                OutlinedButton(
                                    onClick = { vm.sendAssistantMessage(sug) },
                                    modifier = Modifier.fillMaxWidth(),
                                    shape = RoundedCornerShape(12.dp),
                                    border = BorderStroke(1.dp, p.accentBorder),
                                    colors = ButtonDefaults.outlinedButtonColors(
                                        containerColor = p.accentSoft,
                                        contentColor = p.accentInk,
                                    ),
                                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 9.dp),
                                ) {
                                    Text(
                                        text = sug,
                                        fontSize = 12.sp,
                                        color = p.textPrimary,
                                        modifier = Modifier.fillMaxWidth(),
                                    )
                                }
                            }
                        }
                    }
                }
            }
        }

        // Post-Chat CSAT Bar (after >= 3 messages)
        if (!state.aiCsatSubmitted && state.aiMessages.size >= 3) {
            Surface(color = p.subtle, border = BorderStroke(1.dp, p.borderHairline)) {
                if (!csatExpanded) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(horizontal = 14.dp, vertical = 6.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.SpaceBetween,
                    ) {
                        Text(
                            if (isBn) "অভিজ্ঞতা কেমন লাগলো?" else "Rate this consultation:",
                            style = MaterialTheme.typography.labelSmall,
                            color = p.textSecondary,
                        )
                        Row {
                            for (star in 1..5) {
                                IconButton(
                                    onClick = {
                                        csatRating = star
                                        csatExpanded = true
                                    },
                                    modifier = Modifier.size(30.dp),
                                ) {
                                    Icon(Icons.Rounded.StarOutline, contentDescription = "$star stars", tint = p.amber, modifier = Modifier.size(18.dp))
                                }
                            }
                        }
                    }
                } else {
                    Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        InteractiveStarPicker(rating = csatRating, onRatingSelected = { csatRating = it })
                        OutlinedTextField(
                            value = csatComment,
                            onValueChange = { csatComment = it },
                            placeholder = { Text("One-line feedback on AI & support...") },
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth(),
                        )
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            TextButton(onClick = { csatExpanded = false }) { Text("Cancel") }
                            Button(
                                onClick = {
                                    vm.submitChatCsat(
                                        csatRating,
                                        conv?.visitorName ?: state.user?.name ?: "Android Client",
                                        csatComment,
                                    )
                                    csatExpanded = false
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) {
                                Text("Submit Rating", fontSize = 12.sp)
                            }
                        }
                    }
                }
            }
        }

        // Human Telegram Escalation Bar
        if (!isLiveHuman) {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(p.subtle)
                    .padding(horizontal = 14.dp, vertical = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                Text(
                    if (isBn) "সরাসরি শামীমের সাথে কথা?" else "Need a live human engineer?",
                    style = MaterialTheme.typography.labelSmall,
                    color = p.textMuted,
                )
                TextButton(
                    onClick = { showHandoffSheet = true },
                    contentPadding = PaddingValues(horizontal = 8.dp, vertical = 0.dp),
                ) {
                    Text(
                        if (isBn) "টেলিগ্রাম সাপোর্ট →" else "Telegram Handoff →",
                        style = MaterialTheme.typography.labelMedium,
                        color = p.accentInk,
                    )
                }
            }
        }

        // Native Composer + SAF Document Attachment
        Surface(color = p.surface, border = BorderStroke(1.dp, p.borderHairline)) {
            Row(
                modifier = Modifier.fillMaxWidth().padding(10.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                IconButton(
                    onClick = {
                        docPicker.launch(
                            arrayOf(
                                "application/pdf",
                                "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
                                "text/plain",
                                "text/markdown",
                                "image/*",
                            ),
                        )
                    },
                    enabled = !state.aiUploading && !state.aiSending,
                ) {
                    if (state.aiUploading) {
                        CircularProgressIndicator(modifier = Modifier.size(18.dp), strokeWidth = 2.dp, color = p.accent)
                    } else {
                        Icon(Icons.Rounded.AttachFile, contentDescription = "Attach project document", tint = p.textSecondary)
                    }
                }

                OutlinedTextField(
                    value = inputText,
                    onValueChange = { inputText = it },
                    placeholder = {
                        Text(
                            if (isLiveHuman) "Reply to Shamim on Telegram..."
                            else if (isBn) "প্রজেক্ট বা ডকুমেন্ট নিয়ে লিখুন..."
                            else "Ask AI Brain or attach specs...",
                            fontSize = 13.sp,
                        )
                    },
                    singleLine = true,
                    modifier = Modifier.weight(1f),
                    shape = RoundedCornerShape(12.dp),
                )

                FilledIconButton(
                    onClick = {
                        val toSend = inputText
                        inputText = ""
                        vm.sendAssistantMessage(toSend)
                    },
                    enabled = !state.aiSending && inputText.isNotBlank(),
                    colors = IconButtonDefaults.filledIconButtonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    if (state.aiSending) {
                        CircularProgressIndicator(modifier = Modifier.size(18.dp), strokeWidth = 2.dp, color = p.accentFg)
                    } else {
                        Icon(Icons.AutoMirrored.Rounded.Send, contentDescription = "Send")
                    }
                }
            }
        }
        }
    }

    if (showHandoffSheet) {
        var hName by remember { mutableStateOf(conv?.visitorName ?: state.user?.name.orEmpty()) }
        var hEmail by remember { mutableStateOf(conv?.visitorEmail ?: state.user?.email.orEmpty()) }
        var hCompany by remember { mutableStateOf(conv?.visitorCompany.orEmpty()) }
        var hReason by remember { mutableStateOf("") }

        ModalBottomSheet(onDismissRequest = { showHandoffSheet = false }, containerColor = p.surface) {
            Column(
                modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 28.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                Text("Connect Live on Telegram", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
                Text(
                    "With your explicit permission, your chat brief goes directly to Shamim's Telegram Bot and his live replies stream right into this screen.",
                    style = MaterialTheme.typography.bodySmall,
                    color = p.textSecondary,
                )
                OutlinedTextField(value = hName, onValueChange = { hName = it }, label = { Text("Your Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = hEmail, onValueChange = { hEmail = it }, label = { Text("Work Email *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = hCompany, onValueChange = { hCompany = it }, label = { Text("Company (Optional)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = hReason, onValueChange = { hReason = it }, label = { Text("What do you need help with?") }, modifier = Modifier.fillMaxWidth())
                Button(
                    onClick = {
                        vm.escalateToTelegram(hName, hEmail, hCompany, hReason) { showHandoffSheet = false }
                    },
                    enabled = !state.busyAction && hName.isNotBlank() && hEmail.contains("@"),
                    modifier = Modifier.fillMaxWidth(),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    Text(if (state.busyAction) "Escalating..." else "Approve & Connect Telegram", fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

@Composable
private fun ChatBubble(
    msg: AiMessageDto,
    onFeedback: (String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val isVisitor = msg.isVisitor
    val isHumanAdmin = msg.isHumanAdmin

    if (msg.isSystem) {
        Box(modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp), contentAlignment = Alignment.Center) {
            Surface(
                shape = RoundedCornerShape(12.dp),
                color = p.subtle,
                border = BorderStroke(1.dp, p.borderHairline),
            ) {
                Text(
                    text = formatBoldMarkdown(msg.body),
                    style = MaterialTheme.typography.labelSmall,
                    color = p.textSecondary,
                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp),
                )
            }
        }
        return
    }

    Column(
        modifier = Modifier.fillMaxWidth(),
        horizontalAlignment = if (isVisitor) Alignment.End else Alignment.Start,
    ) {
        Surface(
            modifier = Modifier.widthIn(max = 310.dp),
            shape = RoundedCornerShape(14.dp),
            color = when {
                isVisitor -> p.accent
                isHumanAdmin -> p.accentSoft
                else -> p.surface
            },
            border = if (isVisitor) null else BorderStroke(1.dp, if (isHumanAdmin) p.accentBorder else p.borderHairline),
        ) {
            Column(modifier = Modifier.padding(12.dp)) {
                if (isHumanAdmin) {
                    Text(
                        text = "${(msg.senderName ?: "SHAMIM").uppercase()} · LIVE TELEGRAM",
                        style = MaterialTheme.typography.labelSmall,
                        color = p.accentInk,
                    )
                    Spacer(Modifier.height(4.dp))
                }
                Text(
                    text = formatBoldMarkdown(msg.body),
                    style = MaterialTheme.typography.bodyMedium,
                    color = if (isVisitor) p.accentFg else p.textPrimary,
                )
            }
        }
        if (msg.isAi && msg.id > 0) {
            Row(horizontalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.padding(top = 2.dp)) {
                IconButton(onClick = { onFeedback("helpful") }, modifier = Modifier.size(28.dp)) {
                    Icon(
                        Icons.Rounded.ThumbUp,
                        contentDescription = "Helpful",
                        tint = if (msg.feedback == "helpful") p.accent else p.textMuted,
                        modifier = Modifier.size(14.dp),
                    )
                }
                IconButton(onClick = { onFeedback("unhelpful") }, modifier = Modifier.size(28.dp)) {
                    Icon(
                        Icons.Rounded.ThumbDown,
                        contentDescription = "Needs tuning",
                        tint = if (msg.feedback == "unhelpful") p.danger else p.textMuted,
                        modifier = Modifier.size(14.dp),
                    )
                }
            }
        }
    }
}

private fun formatBoldMarkdown(raw: String): AnnotatedString {
    val parts = raw.split("**")
    return buildAnnotatedString {
        parts.forEachIndexed { idx, segment ->
            if (idx % 2 == 1 && idx < parts.lastIndex) {
                withStyle(SpanStyle(fontWeight = FontWeight.Bold)) {
                    append(segment)
                }
            } else {
                append(segment)
            }
        }
    }
}
