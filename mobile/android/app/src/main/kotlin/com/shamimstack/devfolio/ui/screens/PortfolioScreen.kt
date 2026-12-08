package com.shamimstack.devfolio.ui.screens

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.EngagementModelDto
import com.shamimstack.devfolio.core.model.HiringRoleDto
import com.shamimstack.devfolio.core.model.ProjectDto
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppTab
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PortfolioScreen(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current

    var showWriteReview by remember { mutableStateOf(false) }
    var showHireSheet by remember { mutableStateOf(false) }

    if (state.portfolioLoading && state.portfolio == null) {
        LoadingBlock("Loading portfolio...")
        return
    }

    if (state.portfolioError != null && state.portfolio == null) {
        Box(modifier = Modifier.padding(16.dp)) {
            ErrorBanner(
                message = state.portfolioError,
                onRetry = { vm.refreshAll() },
            )
        }
        return
    }

    val portfolio = state.portfolio ?: return
    val visibleReviews = remember(state.allReviews, state.activeReviewCategory) {
        if (state.activeReviewCategory == "all") state.allReviews
        else state.allReviews.filter { it.serviceCategory == state.activeReviewCategory }
    }

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(14.dp),
    ) {
        // Executive Hero Card
        item {
            DevFolioCard(accentBorder = true, accentWash = true) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    StatusPill(
                        text = portfolio.author.availabilityText.ifBlank { "Available for Architecture" },
                        tone = PillTone.Accent,
                        modifier = Modifier.weight(1f, fill = false),
                    )
                    if (state.reviewsSummary.totalReviews > 0) {
                        StatusPill(
                            text = "★ ${String.format("%.1f", state.reviewsSummary.averageRating)} (${state.reviewsSummary.totalReviews})",
                            tone = PillTone.Amber,
                        )
                    }
                }
                Spacer(Modifier.height(12.dp))
                Text(
                    text = portfolio.author.name,
                    style = MaterialTheme.typography.headlineMedium,
                    color = p.textPrimary,
                )
                Spacer(Modifier.height(4.dp))
                Text(
                    text = "${portfolio.author.role} · ${portfolio.author.yearsOfExperience}+ Years",
                    style = MaterialTheme.typography.labelMedium,
                    color = p.accentInk,
                )
                Spacer(Modifier.height(10.dp))
                Text(
                    text = portfolio.author.bio.ifBlank { portfolio.author.tagline },
                    style = MaterialTheme.typography.bodyMedium,
                    color = p.textSecondary,
                )
                Spacer(Modifier.height(14.dp))
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Button(
                        onClick = { vm.selectTab(AppTab.AiBrain) },
                        modifier = Modifier.weight(1f),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Icon(Icons.Rounded.Psychology, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("AI Planner", fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                    }
                    OutlinedButton(
                        onClick = { showHireSheet = true },
                        modifier = Modifier.weight(1f),
                        border = BorderStroke(1.dp, p.borderStrong),
                    ) {
                        Icon(Icons.Rounded.MailOutline, contentDescription = null, modifier = Modifier.size(16.dp), tint = p.textPrimary)
                        Spacer(Modifier.width(6.dp))
                        Text("Hire Shamim", color = p.textPrimary, fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }

        // Stats Grid
        if (portfolio.stats.isNotEmpty()) {
            item {
                val stats = portfolio.stats.take(4)
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    stats.chunked(2).forEach { pair ->
                        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            pair.forEach { stat ->
                                MetricTile(label = stat.label, value = stat.value, modifier = Modifier.weight(1f))
                            }
                        }
                    }
                }
            }
        }

        // Verified Client Satisfaction & Reviews Showcase
        item {
            Spacer(Modifier.height(6.dp))
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = "VERIFIED CLIENT SATISFACTION",
                        style = MaterialTheme.typography.labelMedium,
                        color = p.accentInk,
                    )
                    Text(
                        text = "Client Reviews & Proof",
                        style = MaterialTheme.typography.titleLarge,
                        color = p.textPrimary,
                    )
                }
                FilledTonalButton(
                    onClick = { showWriteReview = true },
                    colors = ButtonDefaults.filledTonalButtonColors(
                        containerColor = p.accentSoft,
                        contentColor = p.accentInk,
                    ),
                ) {
                    Icon(Icons.Rounded.RateReview, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(6.dp))
                    Text("Write Review", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                }
            }
        }

        if (state.reviewsSummary.totalReviews > 0) {
            item {
                RatingDistributionCard(summary = state.reviewsSummary)
            }
        }

        // Category Filter Rail
        if (state.allReviews.isNotEmpty()) {
            item {
                val categories = listOf(
                    "all" to "All (${state.allReviews.size})",
                    "architecture" to "Architecture",
                    "custom_build" to "Custom Build",
                    "marketplace_package" to "Packages",
                    "security_audit" to "Security",
                    "consultation" to "Advisory",
                    "support" to "Support",
                )
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                ) {
                    categories.forEach { (key, label) ->
                        FilterChip(
                            selected = state.activeReviewCategory == key,
                            onClick = { vm.setReviewCategory(key) },
                            label = { Text(label, fontSize = 12.sp) },
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = p.accentSoft,
                                selectedLabelColor = p.accentInk,
                                labelColor = p.textSecondary,
                            ),
                            border = FilterChipDefaults.filterChipBorder(
                                enabled = true,
                                selected = state.activeReviewCategory == key,
                                borderColor = p.borderHairline,
                                selectedBorderColor = p.accentBorder,
                            ),
                        )
                    }
                }
            }

            items(visibleReviews, key = { "rev_${it.publicId}" }) { rev ->
                ReviewCardItem(
                    review = rev,
                    onHelpfulClick = { vm.toggleHelpful(rev.publicId) },
                )
            }
        }

        // Featured Production Case Studies
        if (portfolio.projects.isNotEmpty()) {
            item {
                Text(
                    text = "PRODUCTION CASE STUDIES",
                    style = MaterialTheme.typography.labelMedium,
                    color = p.accentInk,
                    modifier = Modifier.padding(top = 6.dp),
                )
            }
            items(portfolio.projects.take(6), key = { "proj_${it.id}_${it.name}" }) { project ->
                ProjectCard(
                    project = project,
                    onOpenUrl = { url -> openSecureCustomTab(context, url) },
                )
            }
        }

        item { Spacer(Modifier.height(24.dp)) }
    }

    if (showWriteReview) {
        WriteReviewBottomSheet(
            defaultName = state.user?.name.orEmpty(),
            defaultEmail = state.user?.email.orEmpty(),
            busy = state.busyAction,
            onDismiss = { showWriteReview = false },
            onSubmit = { name, email, role, company, cat, proj, rating, headline, body, rec ->
                vm.submitReview(
                    reviewerName = name,
                    reviewerEmail = email,
                    reviewerRole = role,
                    reviewerCompany = company,
                    serviceCategory = cat,
                    projectTitle = proj,
                    rating = rating,
                    headline = headline,
                    body = body,
                    wouldRecommend = rec,
                    onSuccess = { showWriteReview = false },
                )
            },
        )
    }

    if (showHireSheet) {
        HireInquiryBottomSheet(
            defaultName = state.user?.name.orEmpty(),
            defaultEmail = state.user?.email.orEmpty(),
            hiringRoles = portfolio.hiringRoles,
            engagementModels = portfolio.engagementModels,
            busy = state.busyAction,
            onDismiss = { showHireSheet = false },
            onSubmit = { name, email, company, role, engagement, subject, message ->
                vm.submitHireInquiry(
                    name = name,
                    email = email,
                    company = company,
                    type = "hiring",
                    subject = subject,
                    message = message,
                    hiringRole = role,
                    engagementModel = engagement,
                    onSuccess = { showHireSheet = false },
                )
            },
        )
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun ProjectCard(
    project: ProjectDto,
    onOpenUrl: (String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    DevFolioCard {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
        ) {
            Text(
                text = project.name,
                style = MaterialTheme.typography.titleMedium,
                color = p.textPrimary,
                modifier = Modifier.weight(1f),
            )
            if (project.metric.isNotBlank()) {
                StatusPill(project.metric, PillTone.Accent)
            }
        }
        if (project.summary.isNotBlank()) {
            Spacer(Modifier.height(6.dp))
            Text(text = project.summary, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
        }
        if (project.stack.isNotEmpty()) {
            Spacer(Modifier.height(8.dp))
            FlowRow(
                horizontalArrangement = Arrangement.spacedBy(6.dp),
                verticalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                project.stack.take(5).forEach { tech ->
                    StatusPill(tech, PillTone.Neutral)
                }
            }
        }
        if (!project.repoUrl.isNullOrBlank() || !project.liveUrl.isNullOrBlank()) {
            Spacer(Modifier.height(10.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                project.repoUrl?.takeIf { it.isNotBlank() }?.let { url ->
                    OutlinedButton(
                        onClick = { onOpenUrl(url) },
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp),
                        border = BorderStroke(1.dp, p.borderHairline),
                    ) {
                        Text("Source Code", fontSize = 11.sp, color = p.textPrimary)
                    }
                }
                project.liveUrl?.takeIf { it.isNotBlank() }?.let { url ->
                    OutlinedButton(
                        onClick = { onOpenUrl(url) },
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp),
                        border = BorderStroke(1.dp, p.accentBorder),
                    ) {
                        Text("Live / Docs", fontSize = 11.sp, color = p.accentInk)
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WriteReviewBottomSheet(
    title: String = "Share Your Client Experience",
    defaultName: String = "",
    defaultEmail: String = "",
    defaultCategory: String = "custom_build",
    defaultProject: String = "",
    busy: Boolean,
    onDismiss: () -> Unit,
    onSubmit: (
        name: String,
        email: String,
        role: String,
        company: String,
        category: String,
        project: String,
        rating: Int,
        headline: String,
        body: String,
        wouldRecommend: Boolean,
    ) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var rating by remember { mutableIntStateOf(5) }
    var name by remember { mutableStateOf(defaultName) }
    var email by remember { mutableStateOf(defaultEmail) }
    var role by remember { mutableStateOf("") }
    var company by remember { mutableStateOf("") }
    var category by remember { mutableStateOf(defaultCategory) }
    var project by remember { mutableStateOf(defaultProject) }
    var headline by remember { mutableStateOf("") }
    var body by remember { mutableStateOf("") }
    var recommend by remember { mutableStateOf(true) }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        containerColor = p.surface,
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 20.dp)
                .padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text(text = title, style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            InteractiveStarPicker(rating = rating, onRatingSelected = { rating = it })

            OutlinedTextField(
                value = name,
                onValueChange = { name = it },
                label = { Text("Your Name *") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
            )
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(
                    value = company,
                    onValueChange = { company = it },
                    label = { Text("Company") },
                    singleLine = true,
                    modifier = Modifier.weight(1f),
                )
                OutlinedTextField(
                    value = role,
                    onValueChange = { role = it },
                    label = { Text("Role") },
                    singleLine = true,
                    modifier = Modifier.weight(1f),
                )
            }
            OutlinedTextField(
                value = headline,
                onValueChange = { headline = it },
                label = { Text("Headline *") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
            )
            OutlinedTextField(
                value = body,
                onValueChange = { body = it },
                label = { Text("Detailed Feedback (min 15 chars) *") },
                minLines = 3,
                maxLines = 5,
                modifier = Modifier.fillMaxWidth(),
            )
            Row(
                modifier = Modifier.fillMaxWidth(),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                Text("Would recommend Shamim?", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                Switch(checked = recommend, onCheckedChange = { recommend = it })
            }
            Button(
                onClick = { onSubmit(name, email, role, company, category, project, rating, headline, body, recommend) },
                enabled = !busy && name.trim().length >= 2 && headline.trim().length >= 4 && body.trim().length >= 15,
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) {
                Text(if (busy) "Submitting..." else "Submit Verified Feedback", fontWeight = FontWeight.Bold)
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
private fun HireInquiryBottomSheet(
    defaultName: String,
    defaultEmail: String,
    hiringRoles: List<HiringRoleDto>,
    engagementModels: List<EngagementModelDto>,
    busy: Boolean,
    onDismiss: () -> Unit,
    onSubmit: (
        name: String,
        email: String,
        company: String,
        hiringRole: String,
        engagementModel: String,
        subject: String,
        message: String,
    ) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val roles = remember(hiringRoles) {
        hiringRoles.ifEmpty {
            listOf(
                HiringRoleDto("junior_developer", "Junior Developer", "জুনিয়র ডেভেলপার", "Level", "Fast feature delivery, bug fixes, CRUD APIs & tests.", emptyList(), "Hiring Inquiry — Junior Developer Role"),
                HiringRoleDto("mid_level_developer", "Mid-Level Developer", "মিড-লেভেল ডেভেলপার", "Level", "End-to-end feature ownership, APIs & payments.", emptyList(), "Hiring Inquiry — Mid-Level Developer Role"),
                HiringRoleDto("senior_developer", "Senior Developer", "সিনিয়র ডেভেলপার", "Level", "Production architecture, security & mentoring.", emptyList(), "Hiring Inquiry — Senior Developer Role"),
                HiringRoleDto("backend_developer", "Backend Engineer", "ব্যাকএন্ড ইঞ্জিনিয়ার", "Specialty", "Laravel & PHP APIs, payment ledgers & databases.", emptyList(), "Hiring Inquiry — Backend Engineer Role"),
                HiringRoleDto("frontend_developer", "Frontend Engineer", "ফ্রন্টএন্ড ইঞ্জিনিয়ার", "Specialty", "React 19, TypeScript, Tailwind & design systems.", emptyList(), "Hiring Inquiry — Frontend Engineer Role"),
                HiringRoleDto("system_design", "System Design", "সিস্টেম ডিজাইন", "Architecture", "Scalable SaaS blueprints, multi-tenant & caching.", emptyList(), "Hiring Inquiry — System Design & Architecture"),
            )
        }
    }
    val models = remember(engagementModels) {
        engagementModels.ifEmpty {
            listOf(
                EngagementModelDto("full_time", "Full-Time", "ফুল-টাইম"),
                EngagementModelDto("part_time", "Part-Time", "পার্ট-টাইম"),
                EngagementModelDto("contract", "Contract", "কন্ট্রাক্ট"),
                EngagementModelDto("advisory", "Advisory", "অ্যাডভাইজরি"),
            )
        }
    }

    var selectedRole by remember { mutableStateOf(roles.getOrNull(2)?.value ?: roles.first().value) }
    var selectedEngagement by remember { mutableStateOf(models.first().value) }
    var name by remember { mutableStateOf(defaultName) }
    var email by remember { mutableStateOf(defaultEmail) }
    var company by remember { mutableStateOf("") }
    val activeRole = roles.find { it.value == selectedRole } ?: roles.first()
    var subject by remember { mutableStateOf(activeRole.defaultSubject.ifBlank { "Hiring Inquiry — ${activeRole.label}" }) }
    var message by remember { mutableStateOf("") }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .verticalScroll(rememberScrollState())
                .padding(horizontal = 20.dp)
                .padding(bottom = 28.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Text("Hire Shamim — Select Role", style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
            Text(
                text = "Choose any level or specialty track (Junior, Mid-Level, Senior, Backend, Frontend, or System Design).",
                style = MaterialTheme.typography.bodySmall,
                color = p.textSecondary,
            )

            Text("ENGINEERING ROLE", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
            FlowRow(
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                verticalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                roles.forEach { role ->
                    val isSelected = selectedRole == role.value
                    FilterChip(
                        selected = isSelected,
                        onClick = {
                            val prevDefault = roles.find { it.value == selectedRole }?.defaultSubject
                            selectedRole = role.value
                            if (subject.isBlank() || subject == prevDefault || roles.any { it.defaultSubject == subject }) {
                                subject = role.defaultSubject.ifBlank { "Hiring Inquiry — ${role.label}" }
                            }
                        },
                        label = { Text(role.label, fontSize = 12.sp, fontWeight = if (isSelected) FontWeight.SemiBold else FontWeight.Normal) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                            labelColor = p.textSecondary,
                        ),
                        border = FilterChipDefaults.filterChipBorder(
                            enabled = true,
                            selected = isSelected,
                            borderColor = p.borderHairline,
                            selectedBorderColor = p.accentBorder,
                        ),
                    )
                }
            }

            if (activeRole.summary.isNotBlank()) {
                Text(
                    text = activeRole.summary,
                    style = MaterialTheme.typography.bodySmall,
                    color = p.accentInk,
                )
            }

            Text("ENGAGEMENT MODEL", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                models.forEach { m ->
                    val isSelected = selectedEngagement == m.value
                    FilterChip(
                        selected = isSelected,
                        onClick = { selectedEngagement = m.value },
                        label = { Text(m.label, fontSize = 12.sp) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                            labelColor = p.textSecondary,
                        ),
                        border = FilterChipDefaults.filterChipBorder(
                            enabled = true,
                            selected = isSelected,
                            borderColor = p.borderHairline,
                            selectedBorderColor = p.accentBorder,
                        ),
                    )
                }
            }

            OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Your Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = email, onValueChange = { email = it }, label = { Text("Work Email *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = company, onValueChange = { company = it }, label = { Text("Company (Optional)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = subject, onValueChange = { subject = it }, label = { Text("Role / Project Subject *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(value = message, onValueChange = { message = it }, label = { Text("Scope, Stack & Timeline *") }, minLines = 3, modifier = Modifier.fillMaxWidth())
            Button(
                onClick = { onSubmit(name, email, company, selectedRole, selectedEngagement, subject, message) },
                enabled = !busy && name.isNotBlank() && email.contains("@") && subject.length >= 3 && message.length >= 10,
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(12.dp),
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) {
                Text(if (busy) "Sending..." else "Send Role Inquiry", fontWeight = FontWeight.Bold)
            }
        }
    }
}
