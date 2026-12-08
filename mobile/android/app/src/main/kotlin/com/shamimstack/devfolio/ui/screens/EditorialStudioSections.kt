package com.shamimstack.devfolio.ui.screens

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
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.*
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.DevFolioCard
import com.shamimstack.devfolio.ui.components.PillTone
import com.shamimstack.devfolio.ui.components.StatusPill

/**
 * Full Blog & Articles Studio (role-aware: Admin manages all articles, Seller publishes own, User writes drafts).
 */
fun LazyListScope.editorialPostsSection(
    state: DevFolioUiState,
    vm: AppViewModel,
    user: AuthUserDto,
    searchQuery: String,
    onSearchChange: (String) -> Unit,
    onOpenNewPost: () -> Unit,
    onDeleteRequest: (DashboardPostDto) -> Unit,
) {
    item(key = "ed_posts_controls") {
        val p = LocalDevFolioPalette.current
        DevFolioCard(accentBorder = true) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = if (user.canUpdateAnyPost) "EDITORIAL STUDIO" else if (user.canPublishPost) "PUBLISHING STUDIO" else "MY DRAFTS",
                        style = MaterialTheme.typography.labelSmall,
                        color = p.accentInk,
                    )
                    Text(
                        text = "${state.myPosts.size} ${if (state.myPostsStatusFilter == "trashed") "trashed" else "articles"}",
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Bold,
                        color = p.textPrimary,
                    )
                }
                Button(
                    onClick = onOpenNewPost,
                    shape = RoundedCornerShape(11.dp),
                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    contentPadding = PaddingValues(horizontal = 12.dp, vertical = 8.dp),
                ) {
                    Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                    Spacer(Modifier.width(4.dp))
                    Text(
                        if (user.canPublishPost) "Write Article" else "New Draft",
                        fontSize = 12.sp,
                        fontWeight = FontWeight.Bold,
                    )
                }
            }

            Spacer(Modifier.height(10.dp))
            OutlinedTextField(
                value = searchQuery,
                onValueChange = {
                    onSearchChange(it)
                    vm.loadDashboardPosts(query = it)
                },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null, tint = p.textMuted) },
                placeholder = { Text("Search articles by title or slug...", fontSize = 13.sp) },
                singleLine = true,
                shape = RoundedCornerShape(12.dp),
                modifier = Modifier.fillMaxWidth(),
            )

            Spacer(Modifier.height(8.dp))
            val statusFilters = listOf(
                "" to "All",
                "published" to "Published",
                "draft" to "Drafts",
                "archived" to "Archived",
                "trashed" to "Trash (${state.myPostsTrashedCount})",
            )
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                statusFilters.forEach { (key, label) ->
                    val selected = state.myPostsStatusFilter == key
                    FilterChip(
                        selected = selected,
                        onClick = { vm.loadDashboardPosts(query = searchQuery, status = key) },
                        label = { Text(label, fontSize = 11.sp) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                            labelColor = p.textSecondary,
                        ),
                    )
                }
            }

            if (state.taxonomyCategories.isNotEmpty() || user.canManageTaxonomy) {
                Spacer(Modifier.height(6.dp))
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    FilterChip(
                        selected = state.myPostsCategoryFilter == null,
                        onClick = { vm.loadDashboardPosts(query = searchQuery, categoryId = null) },
                        label = { Text("All Groups", fontSize = 11.sp) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                        ),
                    )
                    state.taxonomyCategories.forEach { cat ->
                        FilterChip(
                            selected = state.myPostsCategoryFilter == cat.id,
                            onClick = { vm.loadDashboardPosts(query = searchQuery, categoryId = cat.id) },
                            label = { Text("${cat.name} (${cat.postsCount})", fontSize = 11.sp) },
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = p.accentSoft,
                                selectedLabelColor = p.accentInk,
                            ),
                        )
                    }
                    if (user.canManageTaxonomy) {
                        AssistChip(
                            onClick = { vm.openWorkspaceSection("taxonomy") },
                            label = { Text("+ Manage Groups", fontSize = 11.sp, color = p.accentInk) },
                            leadingIcon = { Icon(Icons.Rounded.Category, contentDescription = null, modifier = Modifier.size(14.dp), tint = p.accentInk) },
                        )
                    }
                }
            }
        }
    }

    if (state.myPosts.isEmpty()) {
        item(key = "ed_posts_empty") {
            val p = LocalDevFolioPalette.current
            DevFolioCard {
                Text("No articles found", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                Spacer(Modifier.height(4.dp))
                Text(
                    "Start writing an engineering post, release note, or tutorial. Assign it to a Blog Group to organize your publication.",
                    style = MaterialTheme.typography.bodySmall,
                    color = p.textSecondary,
                )
            }
        }
    } else {
        items(state.myPosts, key = { "edpost_${it.id}_${it.deletedAt ?: "live"}" }) { post ->
            val p = LocalDevFolioPalette.current
            val isTrashed = state.myPostsStatusFilter == "trashed" || !post.deletedAt.isNullOrBlank()
            val statusTone = when (post.status) {
                "published" -> PillTone.Accent
                "archived" -> PillTone.Amber
                else -> PillTone.Neutral
            }
            DevFolioCard(accentBorder = post.isFeatured) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text(
                        text = post.title,
                        style = MaterialTheme.typography.titleMedium,
                        color = p.textPrimary,
                        modifier = Modifier.weight(1f),
                    )
                    Spacer(Modifier.width(8.dp))
                    StatusPill(if (isTrashed) "Trashed" else post.statusLabel, if (isTrashed) PillTone.Danger else statusTone)
                }

                Spacer(Modifier.height(6.dp))
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    post.category?.let { cat ->
                        StatusPill(cat.name, PillTone.Accent)
                    }
                    if (post.isFeatured) {
                        StatusPill("Featured", PillTone.Amber)
                    }
                    post.tags.take(3).forEach { tag ->
                        StatusPill("#${tag.name}", PillTone.Neutral)
                    }
                }

                post.excerpt?.takeIf { it.isNotBlank() }?.let { ex ->
                    Spacer(Modifier.height(6.dp))
                    Text(ex, style = MaterialTheme.typography.bodySmall, color = p.textSecondary, maxLines = 2)
                }

                Spacer(Modifier.height(6.dp))
                Text(
                    text = buildString {
                        append("${post.readingTime} min read · ${post.viewCount} views")
                        post.author?.name?.takeIf { it.isNotBlank() }?.let { append(" · by $it") }
                    },
                    style = MaterialTheme.typography.labelSmall,
                    color = p.textMuted,
                )

                Spacer(Modifier.height(10.dp))
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    if (isTrashed) {
                        Button(
                            onClick = { vm.restoreUserPost(post.id) },
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                        ) {
                            Icon(Icons.Rounded.RestoreFromTrash, contentDescription = null, modifier = Modifier.size(14.dp))
                            Spacer(Modifier.width(4.dp))
                            Text("Restore", fontSize = 11.sp, fontWeight = FontWeight.Bold)
                        }
                    } else {
                        FilledTonalButton(
                            onClick = { vm.openPostForEditing(post.id) },
                            colors = ButtonDefaults.filledTonalButtonColors(containerColor = p.accentSoft, contentColor = p.accentInk),
                            contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                        ) {
                            Icon(Icons.Rounded.Edit, contentDescription = null, modifier = Modifier.size(14.dp))
                            Spacer(Modifier.width(4.dp))
                            Text("Edit", fontSize = 11.sp, fontWeight = FontWeight.SemiBold)
                        }
                        if (user.canPublishPost) {
                            if (post.status != "published") {
                                Button(
                                    onClick = { vm.publishUserPost(post.id) },
                                    colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                                    contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                                ) { Text("Publish", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                            } else {
                                OutlinedButton(
                                    onClick = { vm.unpublishUserPost(post.id) },
                                    contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                                ) { Text("Unpublish", fontSize = 11.sp, color = p.textPrimary) }
                            }
                        }
                        if (post.status != "archived") {
                            OutlinedButton(
                                onClick = { vm.archiveUserPost(post.id) },
                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                            ) { Text("Archive", fontSize = 11.sp, color = p.textSecondary) }
                        }
                        if (user.canDeletePost) {
                            OutlinedButton(
                                onClick = { onDeleteRequest(post) },
                                border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                            ) { Text("Trash", fontSize = 11.sp, color = p.dangerInk) }
                        }
                    }
                }
            }
        }
    }
}

/**
 * Dedicated Blog Groups (Categories), Tags & Store Categories CRUD Studio.
 */
fun LazyListScope.blogGroupsTaxonomySection(
    state: DevFolioUiState,
    vm: AppViewModel,
    activeTaxTab: String,
    onSelectTaxTab: (String) -> Unit,
    onEditGroup: (PostCategoryDto) -> Unit,
) {
    item(key = "tax_header_tabs") {
        val p = LocalDevFolioPalette.current
        DevFolioCard(accentBorder = true) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text("TAXONOMY & GROUPS", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
                    Text(
                        "${state.taxonomyCategories.size} Groups · ${state.taxonomyTags.size} Tags · ${state.taxonomyProductCategories.size} Store",
                        style = MaterialTheme.typography.bodySmall,
                        color = p.textSecondary,
                    )
                }
                OutlinedButton(
                    onClick = { vm.recountTaxonomyCounters() },
                    enabled = !state.busyAction,
                    contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                ) {
                    Icon(Icons.Rounded.Sync, contentDescription = null, modifier = Modifier.size(14.dp), tint = p.accentInk)
                    Spacer(Modifier.width(4.dp))
                    Text("Recount", fontSize = 11.sp, color = p.accentInk)
                }
            }
            Spacer(Modifier.height(10.dp))
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                listOf(
                    "groups" to "Blog Groups (${state.taxonomyCategories.size})",
                    "tags" to "Tags (${state.taxonomyTags.size})",
                    "store" to "Store Categories (${state.taxonomyProductCategories.size})",
                ).forEach { (key, label) ->
                    FilterChip(
                        selected = activeTaxTab == key,
                        onClick = { onSelectTaxTab(key) },
                        label = { Text(label, fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                        ),
                    )
                }
            }
        }
    }

    when (activeTaxTab) {
        "groups" -> {
            item(key = "tax_create_group") {
                val p = LocalDevFolioPalette.current
                var groupName by remember { mutableStateOf("") }
                var groupDesc by remember { mutableStateOf("") }
                DevFolioCard {
                    Text("CREATE NEW BLOG GROUP", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(
                        value = groupName,
                        onValueChange = { groupName = it },
                        label = { Text("Group Name * (e.g. Laravel Architecture)") },
                        singleLine = true,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(
                        value = groupDesc,
                        onValueChange = { groupDesc = it },
                        label = { Text("Description (optional)") },
                        minLines = 2,
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier.fillMaxWidth(),
                    )
                    Spacer(Modifier.height(10.dp))
                    Button(
                        onClick = {
                            vm.createBlogGroup(groupName, groupDesc) {
                                groupName = ""
                                groupDesc = ""
                            }
                        },
                        enabled = !state.busyAction && groupName.trim().length >= 2,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) {
                        Icon(Icons.Rounded.Add, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Create Blog Group", fontWeight = FontWeight.Bold)
                    }
                }
            }

            if (state.taxonomyCategories.isEmpty()) {
                item(key = "tax_groups_empty") {
                    val p = LocalDevFolioPalette.current
                    DevFolioCard {
                        Text("No blog groups yet. Create your first group above.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            } else {
                items(state.taxonomyCategories, key = { "bgrp_${it.id}" }) { grp ->
                    val p = LocalDevFolioPalette.current
                    DevFolioCard {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text(grp.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                                Text("/blog?category=${grp.slug}", style = MaterialTheme.typography.labelSmall, fontFamily = FontFamily.Monospace, color = p.textMuted)
                            }
                            StatusPill("${grp.postsCount} articles", PillTone.Accent)
                        }
                        grp.description?.takeIf { it.isNotBlank() }?.let { d ->
                            Spacer(Modifier.height(6.dp))
                            Text(d, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                        }
                        Spacer(Modifier.height(8.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            FilledTonalButton(
                                onClick = { onEditGroup(grp) },
                                colors = ButtonDefaults.filledTonalButtonColors(containerColor = p.accentSoft, contentColor = p.accentInk),
                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                            ) { Text("Edit", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) }
                            OutlinedButton(
                                onClick = { vm.deleteBlogGroup(grp.id) },
                                border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                                contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                            ) { Text("Delete", fontSize = 11.sp, color = p.dangerInk) }
                        }
                    }
                }
            }
        }

        "tags" -> {
            item(key = "tax_create_tag") {
                val p = LocalDevFolioPalette.current
                var tagName by remember { mutableStateOf("") }
                DevFolioCard {
                    Text("CREATE NEW BLOG TAG", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(8.dp))
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = tagName,
                            onValueChange = { tagName = it },
                            label = { Text("Tag Name (e.g. php85)") },
                            singleLine = true,
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.weight(1f),
                        )
                        Button(
                            onClick = {
                                vm.createBlogTag(tagName) { tagName = "" }
                            },
                            enabled = !state.busyAction && tagName.trim().length >= 2,
                            shape = RoundedCornerShape(12.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) { Text("Add", fontWeight = FontWeight.Bold) }
                    }
                }
            }
            items(state.taxonomyTags, key = { "btag_${it.id}" }) { tag ->
                val p = LocalDevFolioPalette.current
                DevFolioCard {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text("#${tag.name}", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text("${tag.postsCount} articles · slug: ${tag.slug}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                        IconButton(onClick = { vm.deleteBlogTag(tag.id) }) {
                            Icon(Icons.Rounded.DeleteOutline, contentDescription = "Delete tag", tint = p.dangerInk)
                        }
                    }
                }
            }
        }

        else -> {
            item(key = "tax_create_store_cat") {
                val p = LocalDevFolioPalette.current
                var name by remember { mutableStateOf("") }
                var desc by remember { mutableStateOf("") }
                DevFolioCard {
                    Text("CREATE STORE CATEGORY", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Spacer(Modifier.height(8.dp))
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Category Name *") }, singleLine = true, shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(6.dp))
                    OutlinedTextField(value = desc, onValueChange = { desc = it }, label = { Text("Description") }, singleLine = true, shape = RoundedCornerShape(12.dp), modifier = Modifier.fillMaxWidth())
                    Spacer(Modifier.height(10.dp))
                    Button(
                        onClick = { vm.createStoreCategory(name, desc) { name = ""; desc = "" } },
                        enabled = !state.busyAction && name.trim().length >= 2,
                        modifier = Modifier.fillMaxWidth(),
                        colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                    ) { Text("Create Store Category", fontWeight = FontWeight.Bold) }
                }
            }
            items(state.taxonomyProductCategories, key = { "scat_${it.id}" }) { cat ->
                val p = LocalDevFolioPalette.current
                DevFolioCard {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text(cat.name, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                            Text("${cat.productsCount} packages · ${cat.slug}", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                        IconButton(onClick = { vm.deleteStoreCategory(cat.id) }) {
                            Icon(Icons.Rounded.DeleteOutline, contentDescription = "Delete category", tint = p.dangerInk)
                        }
                    }
                }
            }
        }
    }
}

/**
 * Comment Moderation Queue (Admin / Moderator).
 */
fun LazyListScope.commentModerationSection(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    item(key = "comments_filter_card") {
        val p = LocalDevFolioPalette.current
        DevFolioCard {
            Text("FILTER COMMENTS", style = MaterialTheme.typography.labelSmall, color = p.accentInk)
            Spacer(Modifier.height(8.dp))
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp),
            ) {
                listOf("" to "All", "pending" to "Pending", "approved" to "Approved", "rejected" to "Rejected").forEach { (key, label) ->
                    FilterChip(
                        selected = state.moderationCommentsFilter == key,
                        onClick = { vm.loadModerationComments(key) },
                        label = { Text(label, fontSize = 11.sp) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                        ),
                    )
                }
            }
        }
    }

    if (state.moderationComments.isEmpty()) {
        item(key = "comments_empty") {
            val p = LocalDevFolioPalette.current
            DevFolioCard {
                Text("No comments in this queue.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
            }
        }
    } else {
        items(state.moderationComments, key = { "modc_${it.id}" }) { comment ->
            val p = LocalDevFolioPalette.current
            val tone = when (comment.status) {
                "approved" -> PillTone.Accent
                "pending" -> PillTone.Amber
                else -> PillTone.Danger
            }
            DevFolioCard(accentBorder = comment.status == "pending") {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(modifier = Modifier.weight(1f)) {
                        Text(comment.authorName, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, color = p.textPrimary)
                        comment.postTitle?.let { pt ->
                            Text("On: $pt", style = MaterialTheme.typography.labelSmall, color = p.textMuted, maxLines = 1)
                        }
                    }
                    StatusPill(comment.statusLabel, tone)
                }
                Spacer(Modifier.height(6.dp))
                Text(comment.body, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                Spacer(Modifier.height(10.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (comment.status != "approved") {
                        Button(
                            onClick = { vm.moderateComment(comment.id, "approve") },
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                            contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                        ) { Text("Approve", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                    }
                    if (comment.status != "rejected") {
                        OutlinedButton(
                            onClick = { vm.moderateComment(comment.id, "reject") },
                            contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                        ) { Text("Reject", fontSize = 11.sp, color = p.amberInk) }
                    }
                    OutlinedButton(
                        onClick = { vm.moderateComment(comment.id, "delete") },
                        border = BorderStroke(1.dp, p.danger.copy(alpha = 0.45f)),
                        contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                    ) { Text("Delete", fontSize = 11.sp, color = p.dangerInk) }
                }
            }
        }
    }
}

/**
 * Full Article Writer & Editor Bottom Sheet (supports Create & Edit, Blog Group picker, inline "+ New Group", Tags, Featured & AI Draft).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PostEditorSheet(
    initialPost: DashboardPostDto?,
    categories: List<PostCategoryDto>,
    tags: List<PostTagDto>,
    canPublish: Boolean,
    canFeature: Boolean,
    canManageTaxonomy: Boolean,
    aiConfigured: Boolean,
    aiGenerating: Boolean,
    busy: Boolean,
    onCreateQuickGroup: (String, (PostCategoryDto) -> Unit) -> Unit,
    onCreateQuickTag: (String, (PostTagDto) -> Unit) -> Unit,
    onGenerateAiDraft: (String, (String) -> Unit) -> Unit,
    onDismiss: () -> Unit,
    onSave: (title: String, excerpt: String, body: String, categoryId: Int?, tagIds: List<Int>, isFeatured: Boolean, publishNow: Boolean) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val isEdit = initialPost != null && initialPost.id > 0
    var title by remember(initialPost?.id) { mutableStateOf(initialPost?.title.orEmpty()) }
    var excerpt by remember(initialPost?.id) { mutableStateOf(initialPost?.excerpt.orEmpty()) }
    var body by remember(initialPost?.id) { mutableStateOf(initialPost?.body.orEmpty()) }
    var selectedCategoryId by remember(initialPost?.id) {
        mutableStateOf(initialPost?.categoryId ?: initialPost?.category?.id)
    }
    val selectedTagIds = remember(initialPost?.id) {
        mutableStateListOf<Int>().apply {
            val existing = initialPost?.tagIds?.ifEmpty { initialPost.tags.map { it.id } } ?: emptyList()
            addAll(existing)
        }
    }
    var isFeatured by remember(initialPost?.id) { mutableStateOf(initialPost?.isFeatured ?: false) }
    var showInlineGroupInput by remember { mutableStateOf(false) }
    var newGroupName by remember { mutableStateOf("") }
    var showInlineTagInput by remember { mutableStateOf(false) }
    var newTagName by remember { mutableStateOf("") }

    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    val wordCount = remember(body) {
        body.trim().split(Regex("\\s+")).count { it.isNotBlank() }
    }
    val readingMins = remember(wordCount) { (wordCount / 200).coerceAtLeast(1) }

    ModalBottomSheet(
        onDismissRequest = onDismiss,
        sheetState = sheetState,
        containerColor = p.surface,
    ) {
        LazyColumn(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 20.dp),
            contentPadding = PaddingValues(bottom = 32.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(modifier = Modifier.weight(1f)) {
                        Text(
                            if (isEdit) "EDIT ARTICLE" else if (canPublish) "WRITE & PUBLISH ARTICLE" else "NEW DRAFT",
                            style = MaterialTheme.typography.labelSmall,
                            color = p.accentInk,
                        )
                        Text(
                            if (isEdit) "Update Post Content" else "Article Composer",
                            style = MaterialTheme.typography.titleLarge,
                            color = p.textPrimary,
                        )
                    }
                    StatusPill("$wordCount words · ${readingMins}m", PillTone.Neutral)
                }
            }

            item {
                OutlinedTextField(
                    value = title,
                    onValueChange = { title = it },
                    label = { Text("Article Title *") },
                    singleLine = true,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth(),
                )
            }

            // Blog Group (Category) Selector + Inline "+ New Group" Creator
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("BLOG GROUP (CATEGORY)", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    if (canManageTaxonomy) {
                        TextButton(
                            onClick = { showInlineGroupInput = !showInlineGroupInput },
                            contentPadding = PaddingValues(horizontal = 8.dp, vertical = 2.dp),
                        ) {
                            Text(if (showInlineGroupInput) "Hide" else "+ New Group", fontSize = 11.sp, color = p.accentInk)
                        }
                    }
                }
                if (showInlineGroupInput && canManageTaxonomy) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(bottom = 6.dp),
                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        OutlinedTextField(
                            value = newGroupName,
                            onValueChange = { newGroupName = it },
                            placeholder = { Text("New blog group name...", fontSize = 12.sp) },
                            singleLine = true,
                            modifier = Modifier.weight(1f),
                        )
                        Button(
                            onClick = {
                                onCreateQuickGroup(newGroupName) { created ->
                                    selectedCategoryId = created.id
                                    newGroupName = ""
                                    showInlineGroupInput = false
                                }
                            },
                            enabled = !busy && newGroupName.trim().length >= 2,
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) { Text("Create", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                    }
                }
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    FilterChip(
                        selected = selectedCategoryId == null,
                        onClick = { selectedCategoryId = null },
                        label = { Text("Uncategorized", fontSize = 11.sp) },
                    )
                    categories.forEach { cat ->
                        FilterChip(
                            selected = selectedCategoryId == cat.id,
                            onClick = { selectedCategoryId = cat.id },
                            label = { Text(cat.name, fontSize = 11.sp) },
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = p.accentSoft,
                                selectedLabelColor = p.accentInk,
                            ),
                        )
                    }
                }
            }

            // Tags Multi-Selector + Inline "+ New Tag"
            item {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Text("TAGS (${selectedTagIds.size} selected)", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    if (canManageTaxonomy) {
                        TextButton(
                            onClick = { showInlineTagInput = !showInlineTagInput },
                            contentPadding = PaddingValues(horizontal = 8.dp, vertical = 2.dp),
                        ) {
                            Text(if (showInlineTagInput) "Hide" else "+ New Tag", fontSize = 11.sp, color = p.accentInk)
                        }
                    }
                }
                if (showInlineTagInput && canManageTaxonomy) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(bottom = 6.dp),
                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        OutlinedTextField(
                            value = newTagName,
                            onValueChange = { newTagName = it },
                            placeholder = { Text("New tag name...", fontSize = 12.sp) },
                            singleLine = true,
                            modifier = Modifier.weight(1f),
                        )
                        Button(
                            onClick = {
                                onCreateQuickTag(newTagName) { created ->
                                    if (!selectedTagIds.contains(created.id)) selectedTagIds.add(created.id)
                                    newTagName = ""
                                    showInlineTagInput = false
                                }
                            },
                            enabled = !busy && newTagName.trim().length >= 2,
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) { Text("Add", fontSize = 11.sp, fontWeight = FontWeight.Bold) }
                    }
                }
                if (tags.isNotEmpty()) {
                    Row(
                        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(6.dp),
                    ) {
                        tags.forEach { tag ->
                            val picked = selectedTagIds.contains(tag.id)
                            FilterChip(
                                selected = picked,
                                onClick = {
                                    if (picked) selectedTagIds.remove(tag.id) else selectedTagIds.add(tag.id)
                                },
                                label = { Text("#${tag.name}", fontSize = 11.sp) },
                                colors = FilterChipDefaults.filterChipColors(
                                    selectedContainerColor = p.accentSoft,
                                    selectedLabelColor = p.accentInk,
                                ),
                            )
                        }
                    }
                }
            }

            item {
                OutlinedTextField(
                    value = excerpt,
                    onValueChange = { excerpt = it },
                    label = { Text("Summary / Excerpt (optional)") },
                    minLines = 2,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth(),
                )
            }

            item {
                if (aiConfigured && canPublish) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(bottom = 6.dp),
                        horizontalArrangement = Arrangement.End,
                    ) {
                        FilledTonalButton(
                            onClick = {
                                onGenerateAiDraft(title.ifBlank { "Production Laravel Architecture" }) { generated ->
                                    body = if (body.isBlank()) generated else "$body\n\n$generated"
                                }
                            },
                            enabled = !aiGenerating && title.trim().length >= 3,
                            colors = ButtonDefaults.filledTonalButtonColors(containerColor = p.accentSoft, contentColor = p.accentInk),
                            contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                        ) {
                            Icon(Icons.Rounded.AutoAwesome, contentDescription = null, modifier = Modifier.size(15.dp))
                            Spacer(Modifier.width(5.dp))
                            Text(if (aiGenerating) "Generating Draft..." else "AI Draft Assist", fontSize = 11.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                }
                OutlinedTextField(
                    value = body,
                    onValueChange = { body = it },
                    label = { Text("Article Content (Markdown) *") },
                    minLines = 7,
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth(),
                )
            }

            if (canFeature) {
                item {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(12.dp))
                            .background(p.subtle)
                            .border(1.dp, p.borderHairline, RoundedCornerShape(12.dp))
                            .padding(horizontal = 12.dp, vertical = 8.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Column(modifier = Modifier.weight(1f)) {
                            Text("Feature on Portfolio", style = MaterialTheme.typography.bodySmall, fontWeight = FontWeight.SemiBold, color = p.textPrimary)
                            Text("Highlight this article on the homepage", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                        }
                        Switch(checked = isFeatured, onCheckedChange = { isFeatured = it })
                    }
                }
            }

            item {
                val valid = !busy && title.trim().length >= 3 && body.trim().length >= 10
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        onClick = { onSave(title, excerpt, body, selectedCategoryId, selectedTagIds.toList(), isFeatured, false) },
                        enabled = valid,
                        modifier = Modifier.weight(1f).height(46.dp),
                        shape = RoundedCornerShape(12.dp),
                    ) { Text(if (isEdit) "Save as Draft" else "Save Draft", color = p.textPrimary, fontWeight = FontWeight.SemiBold) }
                    if (canPublish) {
                        Button(
                            onClick = { onSave(title, excerpt, body, selectedCategoryId, selectedTagIds.toList(), isFeatured, true) },
                            enabled = valid,
                            modifier = Modifier.weight(1f).height(46.dp),
                            shape = RoundedCornerShape(12.dp),
                            colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) { Text(if (isEdit) "Save & Publish" else "Publish Live", fontWeight = FontWeight.Bold) }
                    }
                }
            }
        }
    }
}

@Composable
fun EditBlogGroupDialog(
    group: PostCategoryDto,
    busy: Boolean,
    onDismiss: () -> Unit,
    onSave: (name: String, description: String) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var name by remember(group.id) { mutableStateOf(group.name) }
    var desc by remember(group.id) { mutableStateOf(group.description.orEmpty()) }

    AlertDialog(
        onDismissRequest = onDismiss,
        containerColor = p.surface,
        title = { Text("Edit Blog Group", color = p.textPrimary) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Group Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = desc, onValueChange = { desc = it }, label = { Text("Description") }, minLines = 2, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            Button(
                onClick = { onSave(name, desc) },
                enabled = !busy && name.trim().length >= 2,
                colors = ButtonDefaults.buttonColors(containerColor = p.accent, contentColor = p.accentFg),
            ) { Text("Save", fontWeight = FontWeight.Bold) }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Cancel") }
        },
    )
}
