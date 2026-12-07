package com.shamimstack.devfolio.core.security

import android.content.Context
import android.content.SharedPreferences
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import com.shamimstack.devfolio.BuildConfig

interface TokenVault {
    fun getAuthToken(): String?
    fun setAuthToken(token: String?)
    fun getAssistantPublicId(): String?
    fun getAssistantToken(): String?
    fun setAssistantSession(publicId: String?, token: String?)
    fun getApiBaseUrl(): String
    fun setApiBaseUrl(url: String): Boolean
    fun getDarkThemePreference(): Boolean?
    fun setDarkThemePreference(isDark: Boolean)
    fun clearAuth()
}

object ApiUrlPolicy {
    private val DEBUG_HTTP_REGEX = Regex(
        pattern = "^http://(127\\.0\\.0\\.1|10\\.0\\.2\\.2|localhost|192\\.168\\.\\d{1,3}\\.\\d{1,3}|10\\.\\d{1,3}\\.\\d{1,3}\\.\\d{1,3}|172\\.(1[6-9]|2\\d|3[0-1])\\.\\d{1,3}\\.\\d{1,3}|[a-zA-Z0-9-]+\\.(test|local))(:\\d{1,5})?(/.*)?$",
        option = RegexOption.IGNORE_CASE,
    )

    fun normalize(raw: String): String {
        val trimmed = raw.trim().trimEnd('/')
        return if (trimmed.isNotBlank() && !trimmed.endsWith("/api/v1") && !trimmed.contains("/api/")) {
            "$trimmed/api/v1"
        } else {
            trimmed
        }
    }

    fun isAllowed(url: String, allowDebugHttp: Boolean = BuildConfig.DEBUG): Boolean {
        val clean = url.trim()
        if (clean.startsWith("https://", ignoreCase = true) && clean.length > 10) return true
        if (allowDebugHttp && DEBUG_HTTP_REGEX.matches(clean)) return true
        return false
    }
}

class EncryptedTokenVault(context: Context) : TokenVault {
    private val prefs: SharedPreferences = createEncryptedPrefs(context)

    private fun createEncryptedPrefs(context: Context): SharedPreferences {
        return try {
            val masterKey = MasterKey.Builder(context)
                .setKeyScheme(MasterKey.KeyScheme.AES256_GCM)
                .build()
            EncryptedSharedPreferences.create(
                context,
                "devfolio_secure_vault",
                masterKey,
                EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
                EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
            )
        } catch (_: Throwable) {
            // Fallback only if hardware keystore fails on an uninitialized emulator image.
            context.getSharedPreferences("devfolio_fallback_vault", Context.MODE_PRIVATE)
        }
    }

    override fun getAuthToken(): String? = prefs.getString(KEY_AUTH_TOKEN, null)?.takeIf { it.isNotBlank() }

    override fun setAuthToken(token: String?) {
        prefs.edit().apply {
            if (token.isNullOrBlank()) remove(KEY_AUTH_TOKEN) else putString(KEY_AUTH_TOKEN, token.trim())
        }.apply()
    }

    override fun getAssistantPublicId(): String? = prefs.getString(KEY_ASSISTANT_PUBLIC_ID, null)?.takeIf { it.isNotBlank() }

    override fun getAssistantToken(): String? = prefs.getString(KEY_ASSISTANT_TOKEN, null)?.takeIf { it.isNotBlank() }

    override fun setAssistantSession(publicId: String?, token: String?) {
        prefs.edit().apply {
            if (publicId.isNullOrBlank() || token.isNullOrBlank()) {
                remove(KEY_ASSISTANT_PUBLIC_ID)
                remove(KEY_ASSISTANT_TOKEN)
            } else {
                putString(KEY_ASSISTANT_PUBLIC_ID, publicId.trim())
                putString(KEY_ASSISTANT_TOKEN, token.trim())
            }
        }.apply()
    }

    override fun getApiBaseUrl(): String {
        val stored = prefs.getString(KEY_API_BASE_URL, null)?.trim()
        return if (!stored.isNullOrBlank() && ApiUrlPolicy.isAllowed(stored)) {
            stored.trimEnd('/')
        } else {
            BuildConfig.API_BASE_URL.trimEnd('/')
        }
    }

    override fun setApiBaseUrl(url: String): Boolean {
        val normalized = ApiUrlPolicy.normalize(url)
        if (!ApiUrlPolicy.isAllowed(normalized)) return false
        prefs.edit().putString(KEY_API_BASE_URL, normalized).apply()
        return true
    }

    override fun getDarkThemePreference(): Boolean? {
        return if (prefs.contains(KEY_DARK_THEME)) prefs.getBoolean(KEY_DARK_THEME, true) else null
    }

    override fun setDarkThemePreference(isDark: Boolean) {
        prefs.edit().putBoolean(KEY_DARK_THEME, isDark).apply()
    }

    override fun clearAuth() {
        prefs.edit().remove(KEY_AUTH_TOKEN).apply()
    }

    private companion object {
        const val KEY_AUTH_TOKEN = "sanctum_bearer_token"
        const val KEY_ASSISTANT_PUBLIC_ID = "assistant_public_id"
        const val KEY_ASSISTANT_TOKEN = "assistant_session_token"
        const val KEY_API_BASE_URL = "api_base_url"
        const val KEY_DARK_THEME = "dark_theme_pref"
    }
}

class MemoryTokenVault(
    private var baseUrl: String = "http://127.0.0.1:8000/api/v1",
) : TokenVault {
    private var authToken: String? = null
    private var assistantPublicId: String? = null
    private var assistantToken: String? = null
    private var darkTheme: Boolean? = true

    override fun getAuthToken(): String? = authToken
    override fun setAuthToken(token: String?) { authToken = token?.takeIf { it.isNotBlank() } }
    override fun getAssistantPublicId(): String? = assistantPublicId
    override fun getAssistantToken(): String? = assistantToken
    override fun setAssistantSession(publicId: String?, token: String?) {
        assistantPublicId = publicId?.takeIf { it.isNotBlank() }
        assistantToken = token?.takeIf { it.isNotBlank() }
    }
    override fun getApiBaseUrl(): String = baseUrl.trimEnd('/')
    override fun setApiBaseUrl(url: String): Boolean {
        val normalized = ApiUrlPolicy.normalize(url)
        if (!ApiUrlPolicy.isAllowed(normalized, allowDebugHttp = true)) return false
        baseUrl = normalized
        return true
    }
    override fun getDarkThemePreference(): Boolean? = darkTheme
    override fun setDarkThemePreference(isDark: Boolean) { darkTheme = isDark }
    override fun clearAuth() { authToken = null }
}
