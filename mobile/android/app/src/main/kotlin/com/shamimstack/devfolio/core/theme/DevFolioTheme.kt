package com.shamimstack.devfolio.core.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Typography
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.sp

@Immutable
data class DevFolioPalette(
    val canvas: Color,
    val surface: Color,
    val subtle: Color,
    val elevated: Color,
    val textPrimary: Color,
    val textSecondary: Color,
    val textMuted: Color,
    val borderHairline: Color,
    val borderStrong: Color,
    val accent: Color,
    val accentFg: Color,
    val accentSoft: Color,
    val accentInk: Color,
    val accentBorder: Color,
    val amber: Color,
    val amberSoft: Color,
    val amberInk: Color,
    val danger: Color,
    val dangerSoft: Color,
    val dangerInk: Color,
    val isDark: Boolean,
)

private data class AccentTokens(
    val lightAccent: Color,
    val lightFg: Color,
    val darkAccent: Color,
    val darkFg: Color,
)

private val PRESET_ACCENTS: Map<String, AccentTokens> = mapOf(
    "autonomous-emerald" to AccentTokens(
        lightAccent = Color(0xFF0F766E),
        lightFg = Color(0xFFFFFFFF),
        darkAccent = Color(0xFF10B981),
        darkFg = Color(0xFF062019),
    ),
    "whaleforge-ocean" to AccentTokens(
        lightAccent = Color(0xFF0369A1),
        lightFg = Color(0xFFFFFFFF),
        darkAccent = Color(0xFF38BDF8),
        darkFg = Color(0xFF061B29),
    ),
    "neural-violet" to AccentTokens(
        lightAccent = Color(0xFF6D28D9),
        lightFg = Color(0xFFFFFFFF),
        darkAccent = Color(0xFFA78BFA),
        darkFg = Color(0xFF1C0E3D),
    ),
    "command-amber" to AccentTokens(
        lightAccent = Color(0xFFB45309),
        lightFg = Color(0xFFFFFFFF),
        darkAccent = Color(0xFFF59E0B),
        darkFg = Color(0xFF231302),
    ),
    "sentinel-crimson" to AccentTokens(
        lightAccent = Color(0xFFBE123C),
        lightFg = Color(0xFFFFFFFF),
        darkAccent = Color(0xFFFB7185),
        darkFg = Color(0xFF2B0610),
    ),
    "monochrome-studio" to AccentTokens(
        lightAccent = Color(0xFF18181B),
        lightFg = Color(0xFFFFFFFF),
        darkAccent = Color(0xFFF4F4F5),
        darkFg = Color(0xFF09090B),
    ),
)

fun buildPalette(darkTheme: Boolean, presetId: String = "autonomous-emerald"): DevFolioPalette {
    val accentSet = PRESET_ACCENTS[presetId] ?: PRESET_ACCENTS.getValue("autonomous-emerald")
    return if (darkTheme) {
        DevFolioPalette(
            canvas = Color(0xFF0A0D11),
            surface = Color(0xFF11161D),
            subtle = Color(0xFF171E27),
            elevated = Color(0xFF1E2733),
            textPrimary = Color(0xFFF3F6FA),
            textSecondary = Color(0xFFA6B2C2),
            textMuted = Color(0xFF778599),
            borderHairline = Color(0xFF232D3B),
            borderStrong = Color(0xFF344256),
            accent = accentSet.darkAccent,
            accentFg = accentSet.darkFg,
            accentSoft = accentSet.darkAccent.copy(alpha = 0.14f),
            accentInk = accentSet.darkAccent,
            accentBorder = accentSet.darkAccent.copy(alpha = 0.35f),
            amber = Color(0xFFF59E0B),
            amberSoft = Color(0xFF332508),
            amberInk = Color(0xFFFCD34D),
            danger = Color(0xFFFB7185),
            dangerSoft = Color(0xFF36121A),
            dangerInk = Color(0xFFFDA4AF),
            isDark = true,
        )
    } else {
        DevFolioPalette(
            canvas = Color(0xFFF8F7F4),
            surface = Color(0xFFFFFFFF),
            subtle = Color(0xFFF1EFEA),
            elevated = Color(0xFFE7E4DC),
            textPrimary = Color(0xFF14181F),
            textSecondary = Color(0xFF475569),
            textMuted = Color(0xFF64748B),
            borderHairline = Color(0xFFE2DFD7),
            borderStrong = Color(0xFFCBC6BA),
            accent = accentSet.lightAccent,
            accentFg = accentSet.lightFg,
            accentSoft = accentSet.lightAccent.copy(alpha = 0.10f),
            accentInk = accentSet.lightAccent,
            accentBorder = accentSet.lightAccent.copy(alpha = 0.28f),
            amber = Color(0xFFD97706),
            amberSoft = Color(0xFFFEF3C7),
            amberInk = Color(0xFF92400E),
            danger = Color(0xFFE11D48),
            dangerSoft = Color(0xFFFFE4E6),
            dangerInk = Color(0xFF9F1239),
            isDark = false,
        )
    }
}

val LocalDevFolioPalette = staticCompositionLocalOf { buildPalette(darkTheme = true) }

val DevFolioTypography = Typography(
    headlineMedium = TextStyle(
        fontFamily = FontFamily.SansSerif,
        fontWeight = FontWeight.ExtraBold,
        fontSize = 24.sp,
        lineHeight = 30.sp,
        letterSpacing = (-0.5).sp,
    ),
    titleLarge = TextStyle(
        fontFamily = FontFamily.SansSerif,
        fontWeight = FontWeight.Bold,
        fontSize = 19.sp,
        lineHeight = 25.sp,
    ),
    titleMedium = TextStyle(
        fontFamily = FontFamily.SansSerif,
        fontWeight = FontWeight.SemiBold,
        fontSize = 15.sp,
        lineHeight = 21.sp,
    ),
    bodyMedium = TextStyle(
        fontFamily = FontFamily.SansSerif,
        fontWeight = FontWeight.Normal,
        fontSize = 14.sp,
        lineHeight = 20.sp,
    ),
    bodySmall = TextStyle(
        fontFamily = FontFamily.SansSerif,
        fontWeight = FontWeight.Normal,
        fontSize = 12.sp,
        lineHeight = 17.sp,
    ),
    labelMedium = TextStyle(
        fontFamily = FontFamily.Monospace,
        fontWeight = FontWeight.SemiBold,
        fontSize = 11.sp,
        lineHeight = 15.sp,
    ),
    labelSmall = TextStyle(
        fontFamily = FontFamily.Monospace,
        fontWeight = FontWeight.Medium,
        fontSize = 10.sp,
        lineHeight = 14.sp,
    ),
)

@Composable
fun DevFolioTheme(
    darkTheme: Boolean = isSystemInDarkTheme(),
    presetId: String = "autonomous-emerald",
    content: @Composable () -> Unit,
) {
    val palette = buildPalette(darkTheme = darkTheme, presetId = presetId)
    val colorScheme = if (darkTheme) {
        darkColorScheme(
            primary = palette.accent,
            onPrimary = palette.accentFg,
            primaryContainer = palette.accentSoft,
            onPrimaryContainer = palette.accentInk,
            background = palette.canvas,
            onBackground = palette.textPrimary,
            surface = palette.surface,
            onSurface = palette.textPrimary,
            surfaceVariant = palette.subtle,
            onSurfaceVariant = palette.textSecondary,
            outline = palette.borderHairline,
            outlineVariant = palette.borderStrong,
            error = palette.danger,
            onError = Color.White,
        )
    } else {
        lightColorScheme(
            primary = palette.accent,
            onPrimary = palette.accentFg,
            primaryContainer = palette.accentSoft,
            onPrimaryContainer = palette.accentInk,
            background = palette.canvas,
            onBackground = palette.textPrimary,
            surface = palette.surface,
            onSurface = palette.textPrimary,
            surfaceVariant = palette.subtle,
            onSurfaceVariant = palette.textSecondary,
            outline = palette.borderHairline,
            outlineVariant = palette.borderStrong,
            error = palette.danger,
            onError = Color.White,
        )
    }

    CompositionLocalProvider(LocalDevFolioPalette provides palette) {
        MaterialTheme(
            colorScheme = colorScheme,
            typography = DevFolioTypography,
            content = content,
        )
    }
}
