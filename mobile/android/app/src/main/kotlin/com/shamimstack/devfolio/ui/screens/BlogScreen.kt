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
import androidx.compose.material.icons.automirrored.rounded.Send
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.core.model.PostCommentDto
import com.shamimstack.devfolio.core.model.PostDto
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import com.shamimstack.devfolio.ui.AppViewModel
import com.shamimstack.devfolio.ui.DevFolioUiState
import com.shamimstack.devfolio.ui.components.*

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BlogScreen(
    state: DevFolioUiState,
    vm: AppViewModel,
) {
    val p = LocalDevFolioPalette.current
    val context = LocalContext.current
    var query by remember { mutableStateOf("") }
    val user = state.user

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        item {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text("ENGINEERING WRITING", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                    Text("Articles & Blog Groups", style = MaterialTheme.typography.headlineMedium, color = p.textPrimary)
                }
                if (user != null && user.canCreatePost) {
                    FilledTonalButton(
                        onClick = { vm.openWorkspaceSection("my_posts") },
                        shape = RoundedCornerShape(11.dp),
                        contentPadding = PaddingValues(horizontal = 10.dp, vertical = 6.dp),
                        colors = ButtonDefaults.filledTonalButtonColors(
                            containerColor = p.accentSoft,
                            contentColor = p.accentInk,
                        ),
                    ) {
                        Icon(Icons.Rounded.EditNote, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(Modifier.width(4.dp))
                        Text(if (user.canPublishPost) "Write" else "Drafts", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                }
            }

            if (user != null && user.canManageTaxonomy) {
                Spacer(Modifier.height(8.dp))
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(
                        onClick = { vm.openWorkspaceSection("taxonomy") },
                        shape = RoundedCornerShape(10.dp),
                        border = BorderStroke(1.dp, p.accentBorder),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) {
                        Icon(Icons.Rounded.Category, contentDescription = null, modifier = Modifier.size(15.dp), tint = p.accentInk)
                        Spacer(Modifier.width(5.dp))
                        Text("Create / Manage Blog Groups", fontSize = 11.sp, color = p.accentInk, fontWeight = FontWeight.SemiBold)
                    }
                    OutlinedButton(
                        onClick = { vm.openWorkspaceSection("my_posts") },
                        shape = RoundedCornerShape(10.dp),
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp),
                    ) {
                        Icon(Icons.Rounded.PostAdd, contentDescription = null, modifier = Modifier.size(15.dp), tint = p.textPrimary)
                        Spacer(Modifier.width(5.dp))
                        Text("Studio", fontSize = 11.sp, color = p.textPrimary, fontWeight = FontWeight.SemiBold)
                    }
                }
            }

            Spacer(Modifier.height(10.dp))
            OutlinedTextField(
                value = query,
                onValueChange = {
                    query = it
                    vm.loadPosts(query = it, categorySlug = state.activeBlogCategorySlug)
                },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                placeholder = { Text("Search Laravel, SQL, security articles...") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(12.dp),
            )

            // Blog Group (Category) Filter Chips
            if (state.blogCategories.isNotEmpty()) {
                Spacer(Modifier.height(8.dp))
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                ) {
                    FilterChip(
                        selected = state.activeBlogCategorySlug.isBlank(),
                        onClick = { vm.loadPosts(query = query, categorySlug = "") },
                        label = { Text("All Groups", fontSize = 11.sp, fontWeight = FontWeight.SemiBold) },
                        colors = FilterChipDefaults.filterChipColors(
                            selectedContainerColor = p.accentSoft,
                            selectedLabelColor = p.accentInk,
                        ),
                    )
                    state.blogCategories.forEach { cat ->
                        FilterChip(
                            selected = state.activeBlogCategorySlug == cat.slug,
                            onClick = { vm.loadPosts(query = query, categorySlug = cat.slug) },
                            label = {
                                Text(
                                    if (cat.postsCount > 0) "${cat.name} (${cat.postsCount})" else cat.name,
                                    fontSize = 11.sp,
                                    fontWeight = FontWeight.SemiBold,
                                )
                            },
                            colors = FilterChipDefaults.filterChipColors(
                                selectedContainerColor = p.accentSoft,
                                selectedLabelColor = p.accentInk,
                            ),
                        )
                    }
                }
            }
        }

        if (state.postsLoading && state.posts.isEmpty()) {
            item { LoadingBlock("Loading engineering articles...") }
        } else if (state.postsError != null && state.posts.isEmpty()) {
            item { ErrorBanner(state.postsError, onRetry = { vm.loadPosts(query = query, categorySlug = state.activeBlogCategorySlug) }) }
        } else if (state.posts.isEmpty()) {
            item {
                DevFolioCard {
                    Text("No matching articles", style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                    Spacer(Modifier.height(4.dp))
                    Text("Try another search term or switch back to All Groups.", style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                }
            }
        } else {
            items(state.posts, key = { "post_${it.id}" }) { post ->
                DevFolioCard(
                    accentBorder = post.isFeatured,
                    modifier = Modifier.clickable { vm.openPostDetail(post.slug) },
                ) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        StatusPill(post.category?.name ?: "Engineering", PillTone.Accent)
                        Text("${post.readingTime} min read", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                    }
                    Spacer(Modifier.height(8.dp))
                    Text(post.title, style = MaterialTheme.typography.titleMedium, color = p.textPrimary)
                    post.excerpt?.takeIf { it.isNotBlank() }?.let {
                        Spacer(Modifier.height(6.dp))
                        Text(it, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                    if (post.tags.isNotEmpty() || post.author != null) {
                        Spacer(Modifier.height(8.dp))
                        Row(
                            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(6.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            post.author?.name?.takeIf { it.isNotBlank() }?.let { authorName ->
                                Text("By $authorName", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                            }
                            post.tags.take(3).forEach { tag ->
                                StatusPill("#${tag.name}", PillTone.Neutral)
                            }
                        }
                    }
                }
            }
        }

        item { Spacer(Modifier.height(24.dp)) }
    }

    state.activePostDetail?.let { post ->
        ArticleReaderSheet(
            post = post,
            comments = state.activePostComments,
            signedIn = state.user != null,
            postingComment = state.postingComment,
            onDismiss = { vm.closePostDetail() },
            onShare = {
                sharePlainText(
                    context,
                    post.title,
                    "${post.title} — ${state.canonicalSiteUrl.trimEnd('/')}/blog/${post.slug}",
                )
            },
            onPostComment = { body, clear ->
                vm.submitPostComment(post.slug, body, onDone = clear)
            },
            onRequireSignIn = {
                vm.closePostDetail()
                vm.openAuthScreen(registerMode = false)
            },
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun ArticleReaderSheet(
    post: PostDto,
    comments: List<PostCommentDto>,
    signedIn: Boolean,
    postingComment: Boolean,
    onDismiss: () -> Unit,
    onShare: () -> Unit,
    onPostComment: (body: String, onClear: () -> Unit) -> Unit,
    onRequireSignIn: () -> Unit,
) {
    val p = LocalDevFolioPalette.current
    var commentDraft by remember(post.id) { mutableStateOf("") }
    val sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true)
    val readableBody = remember(post.body, post.bodyHtml, post.excerpt) {
        val src = post.body?.takeIf { it.isNotBlank() }
            ?: post.bodyHtml?.replace(Regex("<[^>]+>"), "\n")?.replace(Regex("\\n{3,}"), "\n\n")
            ?: post.excerpt
            ?: ""
        src.trim()
    }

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
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                        post.category?.name?.takeIf { it.isNotBlank() }?.let {
                            StatusPill(it, PillTone.Accent)
                        }
                        StatusPill("${post.readingTime} min · ${post.viewCount} views", PillTone.Neutral)
                    }
                    IconButton(onClick = onShare) {
                        Icon(Icons.Rounded.Share, contentDescription = "Share article", tint = p.textPrimary)
                    }
                }
                Text(post.title, style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
                post.author?.name?.takeIf { it.isNotBlank() }?.let { authorName ->
                    Spacer(Modifier.height(4.dp))
                    Text("Written by $authorName", style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                }
                if (post.tags.isNotEmpty()) {
                    Spacer(Modifier.height(6.dp))
                    Row(modifier = Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        post.tags.forEach { tag -> StatusPill("#${tag.name}", PillTone.Neutral) }
                    }
                }
                HorizontalDivider(color = p.borderHairline, modifier = Modifier.padding(vertical = 10.dp))
                Text(readableBody, style = MaterialTheme.typography.bodyMedium, color = p.textSecondary)
            }

            // Reader Comments Section
            item {
                HorizontalDivider(color = p.borderHairline, modifier = Modifier.padding(vertical = 8.dp))
                Text("DISCUSSION (${comments.size})", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
                Spacer(Modifier.height(8.dp))
                if (signedIn) {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                    ) {
                        OutlinedTextField(
                            value = commentDraft,
                            onValueChange = { commentDraft = it },
                            placeholder = { Text("Add a thoughtful comment...", fontSize = 12.sp) },
                            maxLines = 3,
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.weight(1f),
                        )
                        FilledIconButton(
                            onClick = { onPostComment(commentDraft) { commentDraft = "" } },
                            enabled = commentDraft.trim().length >= 3 && !postingComment,
                            colors = IconButtonDefaults.filledIconButtonColors(containerColor = p.accent, contentColor = p.accentFg),
                        ) {
                            if (postingComment) {
                                CircularProgressIndicator(modifier = Modifier.size(16.dp), strokeWidth = 2.dp, color = p.accentFg)
                            } else {
                                Icon(Icons.AutoMirrored.Rounded.Send, contentDescription = "Post Comment")
                            }
                        }
                    }
                } else {
                    OutlinedButton(
                        onClick = onRequireSignIn,
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(12.dp),
                    ) {
                        Text("Sign in to comment on this article", fontSize = 12.sp, color = p.accentInk)
                    }
                }
            }

            if (comments.isEmpty()) {
                item {
                    Text(
                        "No comments yet. Be the first to share your thoughts.",
                        style = MaterialTheme.typography.bodySmall,
                        color = p.textMuted,
                    )
                }
            } else {
                items(comments, key = { "pcomm_${it.id}" }) { c ->
                    DevFolioCard {
                        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                            Text(c.authorName, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold, color = p.textPrimary)
                            c.createdAt?.take(10)?.let { date ->
                                Text(date, style = MaterialTheme.typography.labelSmall, color = p.textMuted)
                            }
                        }
                        Spacer(Modifier.height(4.dp))
                        Text(c.body, style = MaterialTheme.typography.bodySmall, color = p.textSecondary)
                    }
                }
            }
        }
    }
}
