package com.shamimstack.devfolio.ui.screens

import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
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
                                text = if (isLiveHuman) "Live Telegram Support" else "Self-Learning AI Brain",
                                style = MaterialTheme.typography.titleMedium,
                                color = p.textPrimary,
                            )
                            Text(
                                text = if (conv != null) "Ref ${conv.shortRef} · ${conv.attachments.size}/5 docs" else "Autonomous Project Consultant",
                                style = MaterialTheme.typography.labelSmall,
                                color = p.textMuted,
                            )
                        }
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                        FilterChip(
                            selected = !isBn,
                            onClick = { vm.bootAssistant(forceNew = true, locale = "en") },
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
                            onClick = { vm.bootAssistant(forceNew = true, locale = "bn") },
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
                        IconButton(onClick = { vm.bootAssistant(forceNew = true) }, modifier = Modifier.size(34.dp)) {
                            Icon(Icons.Rounded.Refresh, contentDescription = "New Chat", tint = p.textSecondary, modifier = Modifier.size(18.dp))
                        }
                    }
                }

                // Live Dynamic USD/BDT Pricing Pill if Ready
                val pricing = conv?.pricingEstimate
                if (pricing?.ready == true && !pricing.formattedUsd.isNullOrBlank()) {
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

        // Chat Stream
        if (state.aiLoading && state.aiMessages.isEmpty()) {
            Box(modifier = Modifier.weight(1f), contentAlignment = Alignment.Center) {
                LoadingBlock("Booting AI Brain session...")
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
                                "আমার ব্যবসার জন্য কি প্রজেক্ট লাগবে? আমাকে গাইড করুন",
                                "মার্কেটপ্লেসে কোন কোন প্যাকেজ আছে এবং বাজেট কেমন?",
                                "আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই",
                            )
                        } else {
                            listOf(
                                "Help me plan my next SaaS project & estimate USD/BDT budget",
                                "Which marketplace packages and crypto/Stripe gateways are supported?",
                                "Connect me live with Shamim on Telegram",
                            )
                        }
                        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text(
                                text = if (isBn) "দ্রুত শুরু করুন" else "QUICK LAUNCHERS",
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

                // Follow-up Suggested Chips
                if (state.aiSuggestions.isNotEmpty() && !isLiveHuman) {
                    item {
                        Row(
                            modifier = Modifier.horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                        ) {
                            state.aiSuggestions.forEach { sug ->
                                AssistChip(
                                    onClick = { vm.sendAssistantMessage(sug) },
                                    label = { Text(sug, fontSize = 12.sp) },
                                )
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
                                    vm.submitChatCsat(csatRating, state.user?.name ?: "Android Client", csatComment)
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

    if (showHandoffSheet) {
        var hName by remember { mutableStateOf(state.user?.name.orEmpty()) }
        var hEmail by remember { mutableStateOf(state.user?.email.orEmpty()) }
        var hCompany by remember { mutableStateOf("") }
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
