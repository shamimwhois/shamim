package com.shamimstack.devfolio.ui.screens

import android.content.Context
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.*
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

// =========================================================================
// 1. PORTFOLIO CMS (Owner Profile, Case Studies / Projects, Highlights)
// =========================================================================

fun LazyListScope.portfolioCmsSection(
    state: DevFolioUiState,
    vm: AppViewModel,
    activeCmsTab: String,
    onSelectCmsTab: (String) -> Unit,
    onOpenAddProject: () -> Unit,
    onOpenAddHighlight: () -> Unit,
) {
    val cms = state.adminPortfolioCms
    item(key = "cms_tabs") {
        val p = LocalDevFolioPalette.current
        DevFolioCard(accentBorder = true) {
            Text("PORTFOLIO CONTENT CMS", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
            Spacer(Modifier.height(8.dp))
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                listOf(
                    "profile" to "Owner Profile",
                    "projects" to "Case Studies (${cms?.projects?.size ?: 0})",
                    "highlights" to "Highlights (${cms?.highlights?.size ?: 0})",
                ).forEach { (key, label) ->
                    FilterChip(
                        selected = activeCmsTab == key,
                        onClick = { onSelectCmsTab(key) },
                        label = { Text(label, fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                    )
                }
            }
        }
    }

    if (cms == null) {
        item(key = "cms_loading") { LoadingBlock("Loading Portfolio CMS...") }
        return
    }

    when (activeCmsTab) {
        "profile" -> {
            item(key = "cms_profile_form") {
                val p = LocalDevFolioPalette.current
                val prof = cms.profile
                var name by remember(prof.id) { mutableStateOf(prof.name) }
                var role by remember(prof.id) { mutableStateOf(prof.role) }
                var tagline by remember(prof.id) { mutableStateOf(prof.tagline) }
                var location by remember(prof.id) { mutableStateOf(prof.location) }
                var bio by remember(prof.id) { mutableStateOf(prof.bio) }
                var availabilityStatus by remember(prof.id) { mutableStateOf(prof.availabilityStatus) }
                var availabilityText by remember(prof.id) { mutableStateOf(prof.availabilityText) }
                var responseSla by remember(prof.id) { mutableStateOf(prof.responseSla) }
                var email by remember(prof.id) { mutableStateOf(prof.email.orEmpty()) }
                var githubUrl by remember(prof.id) { mutableStateOf(prof.githubUrl.orEmpty()) }
                var linkedinUrl by remember(prof.id) { mutableStateOf(prof.linkedinUrl.orEmpty()) }

                DevFolioCard {
                    Text("PUBLIC HERO & BIO", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Display Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = role, onValueChange = { role = it }, label = { Text("Headline Role *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = tagline, onValueChange = { tagline = it }, label = { Text("Tagline *") }, minLines = 2, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = bio, onValueChange = { bio = it }, label = { Text("Bio *") }, minLines = 3, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(value = location, onValueChange = { location = it }, label = { Text("Location") }, singleLine = true, modifier = Modifier.weight(1f))
                        OutlinedTextField(value = responseSla, onValueChange = { responseSla = it }, label = { Text("Response SLA") }, singleLine = true, modifier = Modifier.weight(1f))
                    }
                    Spacer(Modifier.height(8.dp))
                    Text("AVAILABILITY STATUS", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        listOf("open" to "Open", "consulting" to "Consulting", "unavailable" to "Busy").forEach { (k, lbl) ->
                            FilterChip(
                                selected = availabilityStatus == k,
                                onClick = { availabilityStatus = k },
                                label = { Text(lbl, fontSize = 11.sp) },
                                colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                            )
                        }
                    }
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = availabilityText, onValueChange = { availabilityText = it }, label = { Text("Availability Banner Text *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = email, onValueChange = { email = it }, label = { Text("Public Contact Email") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = githubUrl, onValueChange = { githubUrl = it }, label = { Text("GitHub HTTPS URL") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = linkedinUrl, onValueChange = { linkedinUrl = it }, label = { Text("LinkedIn HTTPS URL") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(12.dp))
                    Button(
                        onClick = {
                            vm.adminSavePortfolioProfile(
                                prof.copy(
                                    name = name.trim(),
                                    role = role.trim(),
                                    tagline = tagline.trim(),
                                    location = location.trim(),
                                    bio = bio.trim(),
                                    availabilityStatus = availabilityStatus,
                                    availabilityText = availabilityText.trim(),
                                    responseSla = responseSla.trim(),
                                    email = email.trim().ifBlank { null },
                                    githubUrl = githubUrl.trim().ifBlank { null },
                                    linkedinUrl = linkedinUrl.trim().ifBlank { null },
                                ),
                            )
                        },
                        enabled = !state.busyAction && name.isNotBlank() && role.isNotBlank(),
                        modifier = Modifier.fillMaxWidth().height(46.dp),
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) { Text("Save Portfolio Profile", fontWeight = FontWeight.Bold) }
                }
            }
        }

        "projects" -> {
            item(key = "cms_proj_add_btn") {
                val p = LocalDevFolioPalette.current
                Button(
                    onClick = onOpenAddProject,
                    modifier = Modifier.fillMaxWidth().height(44.dp),
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Add New Case Study Project", fontWeight = FontWeight.Bold)
                }
            }
            items(cms.projects, key = { "cmsproj_${it.id}" }) { proj ->
                val p = LocalDevFolioPalette.current
                DevFolioCard(accentBorder = proj.isFeatured) {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(proj.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text("${proj.role} · ${proj.metric}", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                        }
                        IconButton(onClick = { vm.adminDeletePortfolioProject(proj.id) }) {
                            Icon(Icons.Rounded.DeleteOutline, contentDescription = "Delete project", tint = p.dangerInk)
                        }
                    }
                    Spacer(Modifier.height(4.dp))
                    Text(proj.summary, style = MaterialTheme.typography.bodySmall, color = p.textSecondary, maxLines = 3)
                    if (proj.stack.isNotEmpty()) {
                        Spacer(Modifier.height(6.dp))
                        Row(modifier = Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(5.dp)) {
                            proj.stack.take(5).forEach { tech -> StatusPill(tech, PillTone.Neutral) }
                        }
                    }
                }
            }
        }

        else -> {
            item(key = "cms_hl_add_btn") {
                val p = LocalDevFolioPalette.current
                Button(
                    onClick = onOpenAddHighlight,
                    modifier = Modifier.fillMaxWidth().height(44.dp),
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) {
                    Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Add Portfolio Highlight", fontWeight = FontWeight.Bold)
                }
            }
            items(cms.highlights, key = { "cmshl_${it.id}" }) { hl ->
                val p = LocalDevFolioPalette.current
                DevFolioCard {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                        Column(modifier = Modifier.weight(1f)) {
                            StatusPill(hl.kind.replace("_", " ").uppercase(), PillTone.Accent)
                            Spacer(Modifier.height(4.dp))
                            Text(hl.title, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                        }
                        IconButton(onClick = { vm.adminDeletePortfolioHighlight(hl.id) }) {
                            Icon(Icons.Rounded.DeleteOutline, contentDescription = "Delete highlight", tint = p.dangerInk)
                        }
                    }
                    hl.summary?.takeIf { it.isNotBlank() }?.let {
                        Spacer(Modifier.height(4.dp))
                        Text(it, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            }
        }
    }
}

// =========================================================================
// 2. AI BRAIN KNOWLEDGE BASE & TELEGRAM CONSOLE
// =========================================================================

fun LazyListScope.aiBrainAdminSection(
    state: DevFolioUiState,
    vm: AppViewModel,
    onOpenAddEntry: () -> Unit,
) {
    val brain = state.adminBrainOverview
    item(key = "brain_admin_controls") {
        val p = LocalDevFolioPalette.current
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            if (brain != null) {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    MetricTile("Approved", "${brain.stats.approvedEntries}", "Active memory", highlight = true, icon = Icons.Rounded.Psychology, modifier = Modifier.weight(1f))
                    MetricTile("Pending", "${brain.stats.pendingReview}", "Needs review", icon = Icons.Rounded.PendingActions, modifier = Modifier.weight(1f))
                }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    MetricTile("Helpful", "${brain.stats.helpfulVotes}", "Positive votes", icon = Icons.Rounded.ThumbUp, modifier = Modifier.weight(1f))
                    MetricTile("Documents", "${brain.stats.documentsStored}", "Client uploads", icon = Icons.Rounded.Description, modifier = Modifier.weight(1f))
                }
            }
            DevFolioCard(accentBorder = true) {
                Text("AI BRAIN & TELEGRAM CONTROLS", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                Spacer(Modifier.height(10.dp))
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Button(
                        onClick = onOpenAddEntry,
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(11.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Add Memory", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                    FilledTonalButton(
                        onClick = { vm.adminTrainBrainNow() },
                        enabled = !state.busyAction,
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(11.dp),
                        colors = ButtonDefaults.filledTonalButtonColors(containerColor = p.accentSoft, contentColor = p.accentInk),
                    ) {
                        Icon(Icons.Rounded.AutoAwesome, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text("Train Now", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                    }
                }
                Spacer(Modifier.height(8.dp))
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        onClick = { vm.adminSyncTelegramNow() },
                        enabled = !state.busyAction,
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(11.dp),
                    ) { Text("Sync Telegram", fontSize = 11.sp, color = p.textPrimary) }
                    OutlinedButton(
                        onClick = { vm.adminSendTelegramTestNow() },
                        enabled = !state.busyAction,
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(11.dp),
                    ) { Text("Test Telegram Bot", fontSize = 11.sp, color = p.textPrimary) }
                }
            }
        }
    }

    val entries = brain?.entries ?: emptyList()
    if (entries.isEmpty()) {
        item(key = "brain_empty") {
            val p = LocalDevFolioPalette.current
            DevFolioCard {
                Text("No AI knowledge entries yet. Add your first pricing rule, FAQ, or architecture fact.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
            }
        }
    } else {
        items(entries, key = { "bentry_${it.id}" }) { entry ->
            val p = LocalDevFolioPalette.current
            val tone = when (entry.status) {
                "approved" -> PillTone.Accent
                "pending_review" -> PillTone.Amber
                else -> PillTone.Danger
            }
            DevFolioCard {
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                    StatusPill(entry.category.replace("_", " ").uppercase(), PillTone.Neutral)
                    StatusPill("${entry.status.replace("_", " ")} · ${entry.confidenceScore}%", tone)
                }
                Spacer(Modifier.height(6.dp))
                Text(entry.title, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                Spacer(Modifier.height(4.dp))
                Text(entry.content, style = MaterialTheme.typography.bodySmall, color = p.textSecondary, maxLines = 4)
                Spacer(Modifier.height(8.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (entry.status != "approved") {
                        Button(
                            onClick = { vm.adminUpdateBrainEntryStatus(entry.id, "approved") },
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            contentPadding = PaddingValues(horizontal = 10.dp, vertical = 5.dp),
                        ) { Text("Approve", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                    } else {
                        OutlinedButton(
                            onClick = { vm.adminUpdateBrainEntryStatus(entry.id, "quarantined") },
                            contentPadding = PaddingValues(horizontal = 10.dp, vertical = 5.dp),
                        ) { Text("Quarantine", fontSize = 11.sp, color = p.amberInk) }
                    }
                    OutlinedButton(
                        onClick = { vm.adminDeleteBrainEntry(entry.id) },
                        border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                        contentPadding = PaddingValues(horizontal = 10.dp, vertical = 5.dp),
                    ) { Text("Delete", fontSize = 11.sp, color = p.dangerInk) }
                }
            }
        }
    }
}

// =========================================================================
// 3. RBAC ROLES & PERMISSIONS MATRIX
// =========================================================================

fun LazyListScope.rbacMatrixSection(
    state: DevFolioUiState,
    vm: AppViewModel,
    selectedRole: String,
    onSelectRole: (String) -> Unit,
) {
    val matrix = state.adminRbacMatrix
    if (matrix == null) {
        item(key = "rbac_loading") { LoadingBlock("Loading RBAC permission matrix...") }
        return
    }
    val roleObj = matrix.roles.find { it.value == selectedRole } ?: matrix.roles.firstOrNull() ?: return

    item(key = "rbac_role_picker_${roleObj.value}_${matrix.hasCustomRules}") {
        val p = LocalDevFolioPalette.current
        val checkedPerms = remember(roleObj.value, roleObj.permissions) {
            mutableStateListOf<String>().apply { addAll(roleObj.permissions) }
        }

        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            DevFolioCard(accentBorder = true) {
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                    Text("ROLE ACCESS MATRIX", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                    if (matrix.hasCustomRules) {
                        TextButton(onClick = { vm.adminResetRbacDefaults() }) {
                            Text("Reset Defaults", fontSize = 11.sp, color = p.amberInk)
                        }
                    }
                }
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    matrix.roles.forEach { r ->
                        FilterChip(
                            selected = r.value == roleObj.value,
                            onClick = { onSelectRole(r.value) },
                            label = { Text("${r.label} (${r.usersCount})", fontSize = 12.sp, fontWeight = FontWeight.SemiBold) },
                            colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                        )
                    }
                }
                Spacer(Modifier.height(6.dp))
                Text(roleObj.description, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                Spacer(Modifier.height(10.dp))
                Button(
                    onClick = { vm.adminSaveRbacRole(roleObj.value, checkedPerms.toList()) },
                    enabled = !state.busyAction,
                    modifier = Modifier.fillMaxWidth().height(44.dp),
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) { Text("Save ${roleObj.label} Permissions (${checkedPerms.size})", fontWeight = FontWeight.Bold) }
            }

            matrix.groups.forEach { group ->
                DevFolioCard {
                    Text(group.label.uppercase(), style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                    Spacer(Modifier.height(6.dp))
                    group.permissions.forEach { perm ->
                        val isLocked = roleObj.lockedPermissions.contains(perm.value)
                        val isChecked = checkedPerms.contains(perm.value)
                        Row(
                            modifier = Modifier.fillMaxWidth().padding(vertical = 2.dp),
                            verticalAlignment = Alignment.CenterVertically,
                            horizontalArrangement = Arrangement.SpaceBetween,
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text(perm.label, style = MaterialTheme.typography.bodySmall, color = p.textPrimary)
                                Text(perm.value, style = MaterialTheme.typography.labelSmall, fontFamily = FontFamily.Monospace, color = p.textMuted)
                            }
                            if (isLocked) {
                                Icon(Icons.Rounded.Lock, contentDescription = "Locked", tint = p.textMuted, modifier = Modifier.size(16.dp))
                            }
                            Checkbox(
                                checked = isChecked,
                                enabled = !isLocked,
                                onCheckedChange = { now ->
                                    if (now && !checkedPerms.contains(perm.value)) checkedPerms.add(perm.value)
                                    else if (!now && !isLocked) checkedPerms.remove(perm.value)
                                },
                            )
                        }
                    }
                }
            }
        }
    }
}

// =========================================================================
// 4. SITE SETTINGS, ANNOUNCEMENT BANNER, DIAGNOSTICS & AUDIT LOGS
// =========================================================================

fun LazyListScope.settingsAndAuditSection(
    state: DevFolioUiState,
    vm: AppViewModel,
    user: AuthUserDto,
    activeSettingsTab: String,
    onSelectSettingsTab: (String) -> Unit,
) {
    item(key = "settings_tabs") {
        val p = LocalDevFolioPalette.current
        DevFolioCard(accentBorder = true) {
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                if (user.canManageSettings) {
                    FilterChip(
                        selected = activeSettingsTab == "brand",
                        onClick = { onSelectSettingsTab("brand") },
                        label = { Text("Banner & Brand", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                    )
                    FilterChip(
                        selected = activeSettingsTab == "diagnostics",
                        onClick = { onSelectSettingsTab("diagnostics") },
                        label = { Text("Diagnostics", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                    )
                }
                if (user.canViewAuditLogs) {
                    FilterChip(
                        selected = activeSettingsTab == "audit",
                        onClick = { onSelectSettingsTab("audit") },
                        label = { Text("Audit Logs (${state.adminAuditLogs.size})", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                    )
                }
            }
        }
    }

    when (activeSettingsTab) {
        "brand" -> {
            val sets = state.adminSettings
            if (sets == null) {
                item(key = "sets_loading") { LoadingBlock("Loading site settings...") }
            } else {
                item(key = "sets_announcement") {
                    val p = LocalDevFolioPalette.current
                    var enabled by remember(sets.announcement) { mutableStateOf(sets.announcement.enabled) }
                    var text by remember(sets.announcement) { mutableStateOf(sets.announcement.text) }
                    var ctaLabel by remember(sets.announcement) { mutableStateOf(sets.announcement.ctaLabel) }
                    var ctaUrl by remember(sets.announcement) { mutableStateOf(sets.announcement.ctaUrl) }
                    var tone by remember(sets.announcement) { mutableStateOf(sets.announcement.tone.ifBlank { "accent" }) }

                    DevFolioCard {
                        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                            Text("PUBLIC ANNOUNCEMENT BANNER", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                            Switch(checked = enabled, onCheckedChange = { enabled = it })
                        }
                        Spacer(Modifier.height(6.dp))
                        OutlinedTextField(value = text, onValueChange = { text = it }, label = { Text("Banner Message") }, minLines = 2, modifier = Modifier.fillMaxWidth())
                        Spacer(Modifier.height(6.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedTextField(value = ctaLabel, onValueChange = { ctaLabel = it }, label = { Text("CTA Label") }, singleLine = true, modifier = Modifier.weight(1f))
                            OutlinedTextField(value = ctaUrl, onValueChange = { ctaUrl = it }, label = { Text("CTA Path/URL") }, singleLine = true, modifier = Modifier.weight(1f))
                        }
                        Spacer(Modifier.height(8.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            listOf("accent" to "Emerald", "amber" to "Amber", "neutral" to "Neutral").forEach { (k, lbl) ->
                                FilterChip(selected = tone == k, onClick = { tone = k }, label = { Text(lbl, fontSize = 11.sp) })
                            }
                        }
                        Spacer(Modifier.height(10.dp))
                        Button(
                            onClick = { vm.adminSaveAnnouncement(enabled, text, ctaLabel, ctaUrl, tone) },
                            enabled = !state.busyAction,
                            modifier = Modifier.fillMaxWidth(),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) { Text("Save Announcement Banner", fontWeight = FontWeight.Bold) }
                    }
                }

                item(key = "sets_brand_and_cache") {
                    val p = LocalDevFolioPalette.current
                    var brandName by remember(sets) { mutableStateOf(sets.brandName) }
                    var brandMark by remember(sets) { mutableStateOf(sets.brandMark) }
                    var availText by remember(sets) { mutableStateOf(sets.availabilityText) }
                    var billingEmail by remember(sets) { mutableStateOf(sets.billingEmail) }

                    DevFolioCard {
                        Text("BRAND & CACHE", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                        Spacer(Modifier.height(8.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            OutlinedTextField(value = brandName, onValueChange = { brandName = it }, label = { Text("Brand Name") }, singleLine = true, modifier = Modifier.weight(1f))
                            OutlinedTextField(value = brandMark, onValueChange = { brandMark = it }, label = { Text("Mark") }, singleLine = true, modifier = Modifier.weight(1f))
                        }
                        Spacer(Modifier.height(6.dp))
                        OutlinedTextField(value = availText, onValueChange = { availText = it }, label = { Text("Availability Text") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                        Spacer(Modifier.height(6.dp))
                        OutlinedTextField(value = billingEmail, onValueChange = { billingEmail = it }, label = { Text("Billing Email") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                        Spacer(Modifier.height(10.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(
                                onClick = {
                                    vm.adminSaveSettings(
                                        sets.copy(
                                            brandName = brandName.trim(),
                                            brandMark = brandMark.trim(),
                                            availabilityText = availText.trim(),
                                            billingEmail = billingEmail.trim(),
                                        ),
                                    )
                                },
                                enabled = !state.busyAction,
                                modifier = Modifier.weight(1f),
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            ) { Text("Save Settings", fontSize = 12.sp, fontWeight = FontWeight.Bold) }
                            OutlinedButton(
                                onClick = { vm.adminFlushAllCaches() },
                                enabled = !state.busyAction,
                                modifier = Modifier.weight(1f),
                            ) { Text("Flush Cache", fontSize = 12.sp, color = p.amberInk) }
                        }
                    }
                }
            }
        }

        "diagnostics" -> {
            item(key = "sets_diag") {
                val p = LocalDevFolioPalette.current
                val diag = state.adminDiagnostics
                if (diag == null) {
                    LoadingBlock("Loading runtime diagnostics...")
                } else {
                    DevFolioCard(accentBorder = true) {
                        Text("PRODUCTION RUNTIME DIAGNOSTICS", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                        Spacer(Modifier.height(10.dp))
                        val rows = listOf(
                            "PHP Version" to diag.phpVersion,
                            "Laravel Framework" to diag.laravelVersion,
                            "Environment" to diag.environment,
                            "Debug Mode" to if (diag.appDebug) "ON (Warning)" else "OFF (Hardened)",
                            "Database Driver" to diag.databaseDriver,
                            "Cache Store" to "${diag.cacheStore} (v${diag.cacheVersion})",
                            "Queue Driver" to diag.queueConnection,
                            "Session Driver" to diag.sessionDriver,
                            "Storage Writable" to if (diag.storageWritable) "Yes" else "No",
                        )
                        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                            rows.forEach { (k, v) ->
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clip(RoundedCornerShape(10.dp))
                                        .background(p.subtle)
                                        .padding(horizontal = 10.dp, vertical = 7.dp),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                ) {
                                    Text(k, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                                    Text(v, style = MaterialTheme.typography.labelSmall, fontFamily = FontFamily.Monospace, fontWeight = FontWeight.SemiBold, color = p.textPrimary)
                                }
                            }
                        }
                    }
                }
            }
        }

        else -> {
            if (state.adminAuditLogs.isEmpty()) {
                item(key = "audit_empty") {
                    val p = LocalDevFolioPalette.current
                    DevFolioCard { Text("No audit events logged yet.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary) }
                }
            } else {
                items(state.adminAuditLogs, key = { "aud_${it.id}" }) { log ->
                    val p = LocalDevFolioPalette.current
                    DevFolioCard {
                        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                            StatusPill(log.action, PillTone.Accent)
                            Text("#${log.id}", style = MaterialTheme.typography.labelSmall, fontFamily = FontFamily.Monospace, color = p.textMuted)
                        }
                        Spacer(Modifier.height(4.dp))
                        Text(
                            text = buildString {
                                log.actor?.let { append("${it.name} (${it.email})") } ?: append("System")
                                log.auditableType?.let { append(" · $it") }
                                log.auditableId?.let { append(" #$it") }
                            },
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textPrimary,
                        )
                        log.createdAt?.let {
                            Text(it, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                    }
                }
            }
        }
    }
}

// =========================================================================
// 5. ACCOUNT SECURITY CARDS (Change Password, Personal API Tokens)
// =========================================================================

fun LazyListScope.accountSecurityExtraCards(
    state: DevFolioUiState,
    vm: AppViewModel,
    context: Context,
) {
    // Password Change Card
    item(key = "sec_password_card") {
        val p = LocalDevFolioPalette.current
        var currentPw by remember { mutableStateOf("") }
        var newPw by remember { mutableStateOf("") }
        var confirmPw by remember { mutableStateOf("") }
        DevFolioCard {
            Text("PASSWORD & SECURITY", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
            Spacer(Modifier.height(4.dp))
            Text(
                "Updating your password revokes all active API tokens and signs out other sessions.",
                style = MaterialTheme.typography.labelSmall,
                color = p.textMuted,
            )
            Spacer(Modifier.height(10.dp))
            OutlinedTextField(
                value = currentPw,
                onValueChange = { currentPw = it },
                label = { Text("Current Password") },
                visualTransformation = PasswordVisualTransformation(),
                singleLine = true,
                shape = RoundedCornerShape(12.dp),
                modifier = Modifier.fillMaxWidth(),
            )
            Spacer(Modifier.height(8.dp))
            OutlinedTextField(
                value = newPw,
                onValueChange = { newPw = it },
                label = { Text("New Password (8+ chars)") },
                visualTransformation = PasswordVisualTransformation(),
                singleLine = true,
                shape = RoundedCornerShape(12.dp),
                modifier = Modifier.fillMaxWidth(),
            )
            Spacer(Modifier.height(8.dp))
            OutlinedTextField(
                value = confirmPw,
                onValueChange = { confirmPw = it },
                label = { Text("Confirm New Password") },
                visualTransformation = PasswordVisualTransformation(),
                singleLine = true,
                shape = RoundedCornerShape(12.dp),
                modifier = Modifier.fillMaxWidth(),
            )
            Spacer(Modifier.height(10.dp))
            val valid = !state.busyAction && currentPw.isNotBlank() && newPw.length >= 8 && newPw == confirmPw
            Button(
                onClick = {
                    vm.updateAccountPassword(currentPw, newPw) {
                        currentPw = ""; newPw = ""; confirmPw = ""
                    }
                },
                enabled = valid,
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) { Text("Update Password", fontWeight = FontWeight.Bold) }
        }
    }

    // Personal API Tokens Card
    item(key = "sec_tokens_card") {
        val p = LocalDevFolioPalette.current
        var tokenName by remember { mutableStateOf("") }
        DevFolioCard {
            Text("PERSONAL API TOKENS (${state.apiTokens.size})", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
            Spacer(Modifier.height(8.dp))
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(
                    value = tokenName,
                    onValueChange = { tokenName = it },
                    placeholder = { Text("Token label (e.g. CI Script)", fontSize = 12.sp) },
                    singleLine = true,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.weight(1f),
                )
                Button(
                    onClick = { vm.createPersonalApiToken(tokenName) { tokenName = "" } },
                    enabled = !state.busyAction && tokenName.trim().length >= 2,
                    shape = RoundedCornerShape(12.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) { Text("Create", fontWeight = FontWeight.Bold, fontSize = 12.sp) }
            }

            state.newlyCreatedPlainToken?.let { plain ->
                Spacer(Modifier.height(10.dp))
                Surface(
                    shape = RoundedCornerShape(12.dp),
                    color = p.accentSoft,
                    border = BorderStroke(1.dp, p.accentBorder),
                    modifier = Modifier.fillMaxWidth(),
                ) {
                    Column(modifier = Modifier.padding(10.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        Text("COPY TOKEN NOW (SHOWN ONCE)", style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.Bold, color = p.accentInk)
                        Text(plain, style = MaterialTheme.typography.labelSmall, fontFamily = FontFamily.Monospace, color = p.textPrimary)
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Button(
                                onClick = {
                                    copyTextToClipboard(context, "ShamimStack API Token", plain)
                                    vm.showToast("API token copied to clipboard.")
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 4.dp),
                            ) { Text("Copy Token", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                            TextButton(onClick = { vm.clearNewlyCreatedToken() }) { Text("Dismiss", fontSize = 11.sp) }
                        }
                    }
                }
            }

            if (state.apiTokens.isNotEmpty()) {
                Spacer(Modifier.height(10.dp))
                state.apiTokens.forEach { tok ->
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(tok.name, style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.SemiBold, color = p.textPrimary)
                            Text("Created: ${tok.createdAt?.take(10) ?: "Active"}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                        TextButton(onClick = { vm.revokePersonalApiToken(tok.id) }) {
                            Text("Revoke", fontSize = 11.sp, color = p.dangerInk)
                        }
                    }
                }
            }
        }
    }
}

// =========================================================================
// 6. ADMIN MODAL SHEETS (Create User, Edit Gateway, Add Project/Highlight/Brain)
// =========================================================================

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CreateAdminUserSheet(
    busy: Boolean,
    onDismiss: () -> Unit,
    onCreate: (name: String, email: String, password: String, role: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var name by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var role by remember { mutableStateOf("user") }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text("NEW ACCOUNT", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
            Text("Create User Account", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Full Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = email, onValueChange = { email = it }, label = { Text("Email *") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email), modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = password, onValueChange = { password = it }, label = { Text("Password (8+ chars) *") }, visualTransformation = PasswordVisualTransformation(), singleLine = true, modifier = Modifier.fillMaxWidth())
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("user" to "Standard User", "seller" to "Creator / Seller").forEach { (k, lbl) ->
                    FilterChip(
                        selected = role == k,
                        onClick = { role = k },
                        label = { Text(lbl, fontSize = 12.sp) },
                        colors = FilterChipDefaults.filterChipColors(selectedContainerColor = p.accentSoft, selectedLabelColor = p.accentInk),
                    )
                }
            }
            Button(
                onClick = { onCreate(name, email, password, role) },
                enabled = !busy && name.trim().length >= 2 && email.contains("@") && password.length >= 8,
                modifier = Modifier.fillMaxWidth().height(46.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) { Text("Create Account", fontWeight = FontWeight.Bold) }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EditGatewaySheet(
    gateway: AdminGatewayDto,
    busy: Boolean,
    onDismiss: () -> Unit,
    onSave: (isEnabled: Boolean, mode: String, description: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var enabled by remember(gateway.driver) { mutableStateOf(gateway.isEnabled) }
    var mode by remember(gateway.driver) { mutableStateOf(gateway.mode.ifBlank { "live" }) }
    var desc by remember(gateway.driver) { mutableStateOf(gateway.description.orEmpty()) }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text(gateway.displayName, style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween, verticalAlignment = Alignment.CenterVertically) {
                Text("Gateway Enabled", style = MaterialTheme.typography.bodyMedium, color = p.textPrimary)
                Switch(checked = enabled, onCheckedChange = { enabled = it })
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                listOf("live" to "Live Mode", "sandbox" to "Sandbox Mode").forEach { (k, lbl) ->
                    FilterChip(selected = mode == k, onClick = { mode = k }, label = { Text(lbl, fontSize = 12.sp) })
                }
            }
            OutlinedTextField(value = desc, onValueChange = { desc = it }, label = { Text("Description") }, minLines = 2, modifier = Modifier.fillMaxWidth())
            if (gateway.readinessErrors.isNotEmpty()) {
                Text("Note: ${gateway.readinessErrors.joinToString("; ")}", style = MaterialTheme.typography.labelSmall, color = p.amberInk)
            }
            Button(
                onClick = { onSave(enabled, mode, desc) },
                enabled = !busy,
                modifier = Modifier.fillMaxWidth().height(46.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) { Text("Save Gateway", fontWeight = FontWeight.Bold) }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AddPortfolioProjectSheet(
    busy: Boolean,
    onDismiss: () -> Unit,
    onSave: (name: String, role: String, metric: String, scale: String, summary: String, outcome: String, stackCsv: String, liveUrl: String, repoUrl: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var name by remember { mutableStateOf("") }
    var role by remember { mutableStateOf("Lead Systems Architect") }
    var metric by remember { mutableStateOf("99.99% uptime") }
    var scale by remember { mutableStateOf("Enterprise SaaS") }
    var summary by remember { mutableStateOf("") }
    var outcome by remember { mutableStateOf("") }
    var stackCsv by remember { mutableStateOf("Laravel 13, React 19, PostgreSQL, Redis") }
    var liveUrl by remember { mutableStateOf("") }
    var repoUrl by remember { mutableStateOf("") }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        LazyColumn(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp),
            contentPadding = PaddingValues(bottom = 32.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            item { Text("Add Case Study Project", style = MaterialTheme.typography.titleLarge, color = p.textPrimary) }
            item { OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Project Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth()) }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = role, onValueChange = { role = it }, label = { Text("Role *") }, singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(value = metric, onValueChange = { metric = it }, label = { Text("Key Metric *") }, singleLine = true, modifier = Modifier.weight(1f))
                }
            }
            item { OutlinedTextField(value = scale, onValueChange = { scale = it }, label = { Text("Scale *") }, singleLine = true, modifier = Modifier.fillMaxWidth()) }
            item { OutlinedTextField(value = summary, onValueChange = { summary = it }, label = { Text("Summary *") }, minLines = 2, modifier = Modifier.fillMaxWidth()) }
            item { OutlinedTextField(value = outcome, onValueChange = { outcome = it }, label = { Text("Outcome / Impact *") }, minLines = 2, modifier = Modifier.fillMaxWidth()) }
            item { OutlinedTextField(value = stackCsv, onValueChange = { stackCsv = it }, label = { Text("Tech Stack (comma separated) *") }, singleLine = true, modifier = Modifier.fillMaxWidth()) }
            item { OutlinedTextField(value = liveUrl, onValueChange = { liveUrl = it }, label = { Text("Live HTTPS URL (optional)") }, singleLine = true, modifier = Modifier.fillMaxWidth()) }
            item { OutlinedTextField(value = repoUrl, onValueChange = { repoUrl = it }, label = { Text("GitHub Repo HTTPS URL (optional)") }, singleLine = true, modifier = Modifier.fillMaxWidth()) }
            item {
                Button(
                    onClick = { onSave(name, role, metric, scale, summary, outcome, stackCsv, liveUrl, repoUrl) },
                    enabled = !busy && name.isNotBlank() && summary.isNotBlank() && outcome.isNotBlank(),
                    modifier = Modifier.fillMaxWidth().height(46.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                ) { Text("Save Case Study", fontWeight = FontWeight.Bold) }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AddPortfolioHighlightSheet(
    kinds: List<String>,
    busy: Boolean,
    onDismiss: () -> Unit,
    onSave: (kind: String, title: String, summary: String, badge: String, metric: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val availableKinds = kinds.ifEmpty { listOf("why_hire", "stat", "faq") }
    var kind by remember { mutableStateOf(availableKinds.first()) }
    var title by remember { mutableStateOf("") }
    var summary by remember { mutableStateOf("") }
    var badge by remember { mutableStateOf("") }
    var metric by remember { mutableStateOf("") }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            Text("Add Portfolio Highlight", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            Row(modifier = Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                availableKinds.forEach { k ->
                    FilterChip(selected = kind == k, onClick = { kind = k }, label = { Text(k.replace("_", " "), fontSize = 11.sp) })
                }
            }
            OutlinedTextField(value = title, onValueChange = { title = it }, label = { Text("Title *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = summary, onValueChange = { summary = it }, label = { Text("Summary") }, minLines = 2, modifier = Modifier.fillMaxWidth())
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = badge, onValueChange = { badge = it }, label = { Text("Badge") }, singleLine = true, modifier = Modifier.weight(1f))
                OutlinedTextField(value = metric, onValueChange = { metric = it }, label = { Text("Metric") }, singleLine = true, modifier = Modifier.weight(1f))
            }
            Button(
                onClick = { onSave(kind, title, summary, badge, metric) },
                enabled = !busy && title.trim().length >= 2,
                modifier = Modifier.fillMaxWidth().height(46.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) { Text("Save Highlight", fontWeight = FontWeight.Bold) }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AddAiBrainEntrySheet(
    categories: List<String>,
    busy: Boolean,
    onDismiss: () -> Unit,
    onSave: (category: String, title: String, content: String, keywordsCsv: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val cats = categories.ifEmpty { listOf("faq", "pricing_rule", "architecture_pattern", "custom_instruction") }
    var category by remember { mutableStateOf(cats.first()) }
    var title by remember { mutableStateOf("") }
    var content by remember { mutableStateOf("") }
    var keywords by remember { mutableStateOf("") }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp).padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            Text("Teach AI Brain", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            Row(modifier = Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                cats.forEach { c ->
                    FilterChip(selected = category == c, onClick = { category = c }, label = { Text(c.replace("_", " "), fontSize = 11.sp) })
                }
            }
            OutlinedTextField(value = title, onValueChange = { title = it }, label = { Text("Knowledge Title *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = content, onValueChange = { content = it }, label = { Text("Verified Answer / Instruction (10+ chars) *") }, minLines = 4, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = keywords, onValueChange = { keywords = it }, label = { Text("Trigger Keywords (comma separated)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            Button(
                onClick = { onSave(category, title, content, keywords) },
                enabled = !busy && title.trim().length >= 3 && content.trim().length >= 10,
                modifier = Modifier.fillMaxWidth().height(46.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) { Text("Save to AI Brain", fontWeight = FontWeight.Bold) }
        }
    }
}
