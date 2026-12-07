package com.shamimstack.devfolio.ui.screens

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Search
import androidx.compose.material.icons.rounded.Share
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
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

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        item {
            Text("ENGINEERING WRITING", style = MaterialTheme.typography.labelMedium, color = p.accentInk)
            Text("Architecture & Security Notes", style = MaterialTheme.typography.headlineMedium, color = p.textPrimary)
            Spacer(Modifier.height(10.dp))
            OutlinedTextField(
                value = query,
                onValueChange = {
                    query = it
                    vm.loadPosts(it)
                },
                leadingIcon = { Icon(Icons.Rounded.Search, contentDescription = null) },
                placeholder = { Text("Search Laravel, SQL, security articles...") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(12.dp),
            )
        }

        if (state.postsLoading && state.posts.isEmpty()) {
            item { LoadingBlock("Loading engineering articles...") }
        } else if (state.postsError != null && state.posts.isEmpty()) {
            item { ErrorBanner(state.postsError, onRetry = { vm.loadPosts(query) }) }
        } else {
            items(state.posts, key = { "post_${it.id}" }) { post ->
                DevFolioCard(modifier = Modifier.clickable { vm.openPostDetail(post.slug) }) {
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
                }
            }
        }

        item { Spacer(Modifier.height(24.dp)) }
    }

    state.activePostDetail?.let { post ->
        ArticleReaderSheet(
            post = post,
            onDismiss = { vm.closePostDetail() },
            onShare = {
                sharePlainText(
                    context,
                    post.title,
                    "${post.title} — ${state.apiBaseUrl.removeSuffix("/api/v1")}/blog/${post.slug}",
                )
            },
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun ArticleReaderSheet(
    post: PostDto,
    onDismiss: () -> Unit,
    onShare: () -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val readableBody = remember(post.body, post.bodyHtml, post.excerpt) {
        val src = post.body?.takeIf { it.isNotBlank() }
            ?: post.bodyHtml?.replace(Regex("<[^>]+>"), "\n")?.replace(Regex("\\n{3,}"), "\n\n")
            ?: post.excerpt
            ?: ""
        src.trim()
    }

    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = p.surface) {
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
                    StatusPill("${post.readingTime} min read · ${post.viewCount} views", PillTone.Accent)
                    IconButton(onClick = onShare) {
                        Icon(Icons.Rounded.Share, contentDescription = "Share article", tint = p.textPrimary)
                    }
                }
                Text(post.title, style = MaterialTheme.typography.titleLarge, color = p.textPrimary)
                HorizontalDivider(color = p.borderHairline, modifier = Modifier.padding(vertical = 8.dp))
                Text(readableBody, style = MaterialTheme.typography.bodyMedium, color = p.textSecondary)
            }
        }
    }
}
