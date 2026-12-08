package com.shamimstack.devfolio.ui.components

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.browser.customtabs.CustomTabsIntent
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.shamimstack.devfolio.BuildConfig
import com.shamimstack.devfolio.core.model.CustomerReviewDto
import com.shamimstack.devfolio.core.model.CustomerReviewSummaryDto
import com.shamimstack.devfolio.core.security.ApiUrlPolicy
import com.shamimstack.devfolio.core.theme.LocalDevFolioPalette
import kotlin.math.roundToInt

fun openSecureCustomTab(context: Context, rawUrl: String): Boolean {
    val clean = rawUrl.trim()
    val allowed = ApiUrlPolicy.isAllowed(clean, allowDebugHttp = BuildConfig.DEBUG)
    if (!allowed) return false
    return try {
        val intent = CustomTabsIntent.Builder().setShowTitle(true).build()
        intent.launchUrl(context, Uri.parse(clean))
        true
    } catch (_: Throwable) {
        try {
            context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(clean)))
            true
        } catch (_: Throwable) {
            false
        }
    }
}

fun sharePlainText(context: Context, title: String, text: String) {
    val send = Intent(Intent.ACTION_SEND).apply {
        type = "text/plain"
        putExtra(Intent.EXTRA_SUBJECT, title)
        putExtra(Intent.EXTRA_TEXT, text)
    }
    context.startActivity(Intent.createChooser(send, title))
}

fun copyTextToClipboard(context: Context, label: String, text: String) {
    val cm = context.getSystemService(Context.CLIPBOARD_SERVICE) as? ClipboardManager ?: return
    cm.setPrimaryClip(ClipData.newPlainText(label, text))
}

@Composable
fun DevFolioCard(
    modifier: Modifier = Modifier,
    accentBorder: Boolean = false,
    accentWash: Boolean = false,
    content: @Composable ColumnScope.() -> Unit,
) {
    val p = LocalDevFolioPalette.current
    Surface(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(18.dp),
        color = p.surface,
        border = BorderStroke(1.dp, if (accentBorder) p.accentBorder else p.borderHairline),
        shadowElevation = if (p.isDark) 0.dp else 1.dp,
    ) {
        val innerModifier = if (accentWash) {
            Modifier
                .fillMaxWidth()
                .background(
                    Brush.verticalGradient(
                        colors = listOf(
                            p.accent.copy(alpha = if (p.isDark) 0.14f else 0.08f),
                            Color.Transparent,
                        ),
                    ),
                )
                .padding(16.dp)
        } else {
            Modifier.fillMaxWidth().padding(16.dp)
        }
        Column(modifier = innerModifier, content = content)
    }
}

enum class PillTone { Accent, Neutral, Amber, Danger }

@Composable
fun StatusPill(
    text: String,
    tone: PillTone = PillTone.Neutral,
    modifier: Modifier = Modifier,
) {
    val p = LocalDevFolioPalette.current
    val (bg, fg, border) = when (tone) {
        PillTone.Accent -> Triple(p.accentSoft, p.accentInk, p.accentBorder)
        PillTone.Amber -> Triple(p.amberSoft, p.amberInk, p.amber.copy(alpha = 0.35f))
        PillTone.Danger -> Triple(p.dangerSoft, p.dangerInk, p.danger.copy(alpha = 0.35f))
        PillTone.Neutral -> Triple(p.subtle, p.textSecondary, p.borderHairline)
    }
    Box(
        modifier = modifier
            .clip(RoundedCornerShape(999.dp))
            .background(bg)
            .border(1.dp, border, RoundedCornerShape(999.dp))
            .padding(horizontal = 9.dp, vertical = 4.dp),
    ) {
        Text(
            text = text,
            color = fg,
            style = MaterialTheme.typography.labelSmall.copy(fontWeight = FontWeight.SemiBold),
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
    }
}

@Composable
fun StarRatingRow(
    rating: Double,
    showNumeric: Boolean = true,
    starSizeDp: Int = 15,
) {
    val p = LocalDevFolioPalette.current
    val filledCount = rating.roundToInt().coerceIn(0, 5)
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(2.dp)) {
        for (i in 1..5) {
            Icon(
                imageVector = if (i <= filledCount) Icons.Rounded.Star else Icons.Rounded.StarOutline,
                contentDescription = null,
                tint = if (i <= filledCount) p.amber else p.borderStrong,
                modifier = Modifier.size(starSizeDp.dp),
            )
        }
        if (showNumeric) {
            Spacer(Modifier.width(4.dp))
            Text(
                text = String.format("%.1f", rating),
                style = MaterialTheme.typography.labelMedium,
                color = p.textPrimary,
            )
        }
    }
}

@Composable
fun InteractiveStarPicker(
    rating: Int,
    onRatingSelected: (Int) -> Unit,
) {
    val p = LocalDevFolioPalette.current
    val labels = mapOf(1 to "Needs work", 2 to "Fair", 3 to "Good", 4 to "Great", 5 to "Exceptional")
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
        for (star in 1..5) {
            IconButton(
                onClick = { onRatingSelected(star) },
                modifier = Modifier.size(40.dp),
            ) {
                Icon(
                    imageVector = if (star <= rating) Icons.Rounded.Star else Icons.Rounded.StarOutline,
                    contentDescription = "$star stars",
                    tint = if (star <= rating) p.amber else p.borderStrong,
                    modifier = Modifier.size(28.dp),
                )
            }
        }
        Spacer(Modifier.width(6.dp))
        Text(
            text = "${rating}.0 · ${labels[rating] ?: ""}",
            style = MaterialTheme.typography.labelMedium,
            color = p.textSecondary,
        )
    }
}

@Composable
fun MetricTile(
    label: String,
    value: String,
    hint: String? = null,
    highlight: Boolean = false,
    icon: ImageVector? = null,
    modifier: Modifier = Modifier,
) {
    val p = LocalDevFolioPalette.current
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(16.dp),
        color = if (highlight) p.accentSoft else p.surface,
        border = BorderStroke(1.dp, if (highlight) p.accentBorder else p.borderHairline),
    ) {
        Column(modifier = Modifier.padding(14.dp)) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(
                    text = label.uppercase(),
                    style = MaterialTheme.typography.labelSmall,
                    color = if (highlight) p.accentInk else p.textMuted,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f),
                )
                if (icon != null) {
                    Icon(
                        imageVector = icon,
                        contentDescription = null,
                        tint = if (highlight) p.accent else p.textMuted,
                        modifier = Modifier.size(16.dp),
                    )
                }
            }
            Spacer(Modifier.height(6.dp))
            Text(
                text = value,
                fontFamily = FontFamily.Monospace,
                fontWeight = FontWeight.ExtraBold,
                fontSize = 22.sp,
                color = if (highlight) p.accentInk else p.textPrimary,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
            if (!hint.isNullOrBlank()) {
                Spacer(Modifier.height(3.dp))
                Text(
                    text = hint,
                    style = MaterialTheme.typography.bodySmall,
                    color = p.textSecondary,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                )
            }
        }
    }
}

@Composable
fun RatingDistributionCard(summary: CustomerReviewSummaryDto) {
    val p = LocalDevFolioPalette.current
    val total = summary.totalReviews.coerceAtLeast(1)

    DevFolioCard(accentBorder = true) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
        ) {
            Column {
                Row(verticalAlignment = Alignment.Bottom, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text(
                        text = String.format("%.1f", summary.averageRating),
                        fontFamily = FontFamily.Monospace,
                        fontWeight = FontWeight.ExtraBold,
                        fontSize = 36.sp,
                        color = p.textPrimary,
                    )
                    Text(
                        text = "/ 5.0",
                        style = MaterialTheme.typography.labelMedium,
                        color = p.textMuted,
                        modifier = Modifier.padding(bottom = 6.dp),
                    )
                }
                StarRatingRow(rating = summary.averageRating, showNumeric = false, starSizeDp = 18)
            }
            Column(horizontalAlignment = Alignment.End, verticalArrangement = Arrangement.spacedBy(6.dp)) {
                StatusPill("${summary.verifiedCount} Verified", PillTone.Accent)
                StatusPill("${summary.recommendRate}% Recommend", PillTone.Neutral)
            }
        }

        Spacer(Modifier.height(14.dp))

        for (star in 5 downTo 1) {
            val count = summary.distribution[star.toString()] ?: 0
            val ratio = if (summary.totalReviews > 0) count.toFloat() / total.toFloat() else 0f
            val pct = (ratio * 100f).roundToInt()
            Row(
                modifier = Modifier.fillMaxWidth().padding(vertical = 2.dp),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                Text(
                    text = "${star}★",
                    style = MaterialTheme.typography.labelSmall,
                    color = p.textSecondary,
                    modifier = Modifier.width(24.dp),
                )
                Box(
                    modifier = Modifier
                        .weight(1f)
                        .height(7.dp)
                        .clip(RoundedCornerShape(99.dp))
                        .background(p.subtle),
                ) {
                    Box(
                        modifier = Modifier
                            .fillMaxHeight()
                            .fillMaxWidth(ratio.coerceIn(0f, 1f))
                            .clip(RoundedCornerShape(99.dp))
                            .background(p.accent),
                    )
                }
                Text(
                    text = "$pct%",
                    style = MaterialTheme.typography.labelSmall,
                    color = p.textMuted,
                    modifier = Modifier.width(34.dp),
                )
            }
        }

        val q = summary.subRatings.quality
        val c = summary.subRatings.communication
        val t = summary.subRatings.timeliness
        if (q != null || c != null || t != null) {
            Spacer(Modifier.height(12.dp))
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                if (q != null) MetricTile("Quality", String.format("%.1f", q), modifier = Modifier.weight(1f))
                if (c != null) MetricTile("Comms", String.format("%.1f", c), modifier = Modifier.weight(1f))
                if (t != null) MetricTile("Delivery", String.format("%.1f", t), modifier = Modifier.weight(1f))
            }
        }
    }
}

@Composable
fun ReviewCardItem(
    review: CustomerReviewDto,
    onHelpfulClick: (() -> Unit)? = null,
) {
    val p = LocalDevFolioPalette.current
    DevFolioCard {
        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
        ) {
            StarRatingRow(rating = review.rating.toDouble(), showNumeric = true)
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                if (review.isVerified) {
                    StatusPill(review.verificationLabel ?: "Verified", PillTone.Accent)
                }
                StatusPill(review.serviceCategoryLabel, PillTone.Neutral)
            }
        }

        if (!review.outcomeHighlight.isNullOrBlank()) {
            Spacer(Modifier.height(10.dp))
            Box(
                modifier = Modifier
                    .clip(RoundedCornerShape(8.dp))
                    .background(p.accentSoft)
                    .border(1.dp, p.accentBorder, RoundedCornerShape(8.dp))
                    .padding(horizontal = 10.dp, vertical = 6.dp),
            ) {
                Text(
                    text = "↗ ${review.outcomeHighlight}",
                    style = MaterialTheme.typography.labelSmall,
                    color = p.accentInk,
                )
            }
        }

        Spacer(Modifier.height(10.dp))
        Text(
            text = "“${review.headline}”",
            style = MaterialTheme.typography.titleMedium,
            color = p.textPrimary,
        )
        Spacer(Modifier.height(6.dp))
        Text(
            text = review.body,
            style = MaterialTheme.typography.bodyMedium,
            color = p.textSecondary,
        )

        if (!review.adminReply.isNullOrBlank()) {
            Spacer(Modifier.height(10.dp))
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .clip(RoundedCornerShape(10.dp))
                    .background(p.subtle)
                    .border(1.dp, p.borderHairline, RoundedCornerShape(10.dp))
                    .padding(10.dp),
            ) {
                Text(
                    text = "SHAMIM HOSSAIN · FOUNDER REPLY",
                    style = MaterialTheme.typography.labelSmall,
                    color = p.accentInk,
                )
                Spacer(Modifier.height(4.dp))
                Text(
                    text = review.adminReply,
                    style = MaterialTheme.typography.bodySmall,
                    color = p.textSecondary,
                )
            }
        }

        Spacer(Modifier.height(12.dp))
        HorizontalDivider(color = p.borderHairline)
        Spacer(Modifier.height(10.dp))

        Row(
            modifier = Modifier.fillMaxWidth(),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.SpaceBetween,
        ) {
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                Box(
                    modifier = Modifier
                        .size(34.dp)
                        .clip(CircleShape)
                        .background(p.accentSoft)
                        .border(1.dp, p.accentBorder, CircleShape),
                    contentAlignment = Alignment.Center,
                ) {
                    Text(
                        text = review.reviewerInitials,
                        style = MaterialTheme.typography.labelMedium,
                        color = p.accentInk,
                    )
                }
                Spacer(Modifier.width(10.dp))
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = review.reviewerName,
                        style = MaterialTheme.typography.titleMedium.copy(fontSize = 13.sp),
                        color = p.textPrimary,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                    val subtitle = listOfNotNull(review.reviewerRole, review.reviewerCompany)
                        .filter { it.isNotBlank() }
                        .joinToString(" · ")
                    if (subtitle.isNotBlank()) {
                        Text(
                            text = subtitle,
                            style = MaterialTheme.typography.bodySmall,
                            color = p.textMuted,
                            maxLines = 1,
                            overflow = TextOverflow.Ellipsis,
                        )
                    }
                }
            }

            if (onHelpfulClick != null) {
                Surface(
                    shape = RoundedCornerShape(10.dp),
                    color = if (review.viewerVoted) p.accentSoft else p.subtle,
                    border = BorderStroke(1.dp, if (review.viewerVoted) p.accentBorder else p.borderHairline),
                    modifier = Modifier.clickable { onHelpfulClick() },
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(4.dp),
                    ) {
                        Icon(
                            imageVector = Icons.Rounded.ThumbUp,
                            contentDescription = "Helpful",
                            tint = if (review.viewerVoted) p.accent else p.textSecondary,
                            modifier = Modifier.size(13.dp),
                        )
                        Text(
                            text = review.helpfulCount.toString(),
                            style = MaterialTheme.typography.labelMedium,
                            color = if (review.viewerVoted) p.accentInk else p.textSecondary,
                        )
                    }
                }
            }
        }
    }
}

@Composable
fun LoadingBlock(label: String = "Loading live telemetry...") {
    val p = LocalDevFolioPalette.current
    Column(
        modifier = Modifier.fillMaxWidth().padding(vertical = 48.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        CircularProgressIndicator(color = p.accent, strokeWidth = 3.dp)
        Text(text = label, style = MaterialTheme.typography.labelMedium, color = p.textMuted)
    }
}

@Composable
fun ErrorBanner(
    message: String,
    onRetry: (() -> Unit)? = null,
    secondaryLabel: String? = null,
    onSecondaryAction: (() -> Unit)? = null,
) {
    val p = LocalDevFolioPalette.current
    Surface(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(14.dp),
        color = p.dangerSoft,
        border = BorderStroke(1.dp, p.danger.copy(alpha = 0.4f)),
    ) {
        Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(
                text = message,
                style = MaterialTheme.typography.bodySmall,
                color = p.dangerInk,
            )
            if (onRetry != null || (secondaryLabel != null && onSecondaryAction != null)) {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (onRetry != null) {
                        Button(
                            onClick = onRetry,
                            colors = ButtonDefaults.buttonColors(containerColor = p.danger, contentColor = Color.White),
                            contentPadding = PaddingValues(horizontal = 14.dp, vertical = 6.dp),
                        ) {
                            Text("Retry", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                        }
                    }
                    if (secondaryLabel != null && onSecondaryAction != null) {
                        OutlinedButton(
                            onClick = onSecondaryAction,
                            border = BorderStroke(1.dp, p.danger.copy(alpha = 0.5f)),
                            contentPadding = PaddingValues(horizontal = 14.dp, vertical = 6.dp),
                        ) {
                            Text(secondaryLabel, fontSize = 12.sp, color = p.dangerInk, fontWeight = FontWeight.SemiBold)
                        }
                    }
                }
            }
        }
    }
}
