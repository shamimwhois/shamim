package com.shamimstack.devfolio.core.security

import android.content.Context
import android.content.SharedPreferences
import androidx.security.crypto.EncryptedSharedPreferences
import androidx.security.crypto.MasterKey
import com.shamimstack.devfolio.BuildConfig
import java.net.URI

data class AssistantCustomerInfo(
    val name: String = "",
    val email: String = "",
    val phone: String = "",
    val company: String = "",
    val topic: String = "consulting",
)

interface TokenVault {
    fun getAuthToken(): String?
    fun setAuthToken(token: String?)
    fun getAssistantPublicId(): String?
    fun getAssistantToken(): String?
    fun setAssistantSession(publicId: String?, token: String?)
    fun getAssistantCustomerInfo(): AssistantCustomerInfo
    fun setAssistantCustomerInfo(info: AssistantCustomerInfo)
    fun getApiBaseUrl(): String
    fun setApiBaseUrl(url: String): Boolean
    fun getDarkThemePreference(): Boolean?
    fun setDarkThemePreference(isDark: Boolean)
    fun getThemePresetPreference(): String?
    fun setThemePresetPreference(preset: String)
    fun getLastNotificationId(): Int
    fun setLastNotificationId(id: Int)
    fun clearAuth()
}

object ApiUrlPolicy {
    private val CONTROL_OR_SPACE = Regex("[\\u0000-\\u0020\\u007F]")
    private val DEBUG_HTTP_HOST = Regex(
        pattern = "^(127\\.0\\.0\\.1|10\\.0\\.2\\.2|localhost|192\\.168\\.\\d{1,3}\\.\\d{1,3}|10\\.\\d{1,3}\\.\\d{1,3}\\.\\d{1,3}|172\\.(1[6-9]|2\\d|3[0-1])\\.\\d{1,3}\\.\\d{1,3}|[a-zA-Z0-9-]+\\.(test|local))$",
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
        if (clean.isBlank() || CONTROL_OR_SPACE.containsMatchIn(clean)) return false
        val uri = try {
            URI(clean)
        } catch (_: Throwable) {
            return false
        }
        val scheme = uri.scheme?.lowercase() ?: return false
        val host = uri.host?.trim()?.lowercase() ?: return false
        if (host.isBlank() || !uri.userInfo.isNullOrBlank()) return false
        if (uri.port != -1 && (uri.port < 1 || uri.port > 65535)) return false

        if (scheme == "https") return true
        if (allowDebugHttp && scheme == "http" && DEBUG_HTTP_HOST.matches(host)) return true
        return false
    }
}

class EncryptedTokenVault(context: Context) : TokenVault {
    private val appContext = context.applicationContext
    private val encryptedPrefs: SharedPreferences? = createEncryptedPrefs(appContext)
    private val nonSensitivePrefs: SharedPreferences =
        appContext.getSharedPreferences("devfolio_ui_prefs", Context.MODE_PRIVATE)

    // Volatile in-memory secret store used only if hardware Keystore is unavailable in release builds,
    // ensuring Sanctum tokens are NEVER written to plaintext SharedPreferences on disk in production.
    @Volatile
    private var memoryAuthToken: String? = null

    @Volatile
    private var memoryAssistantPublicId: String? = null

    @Volatile
    private var memoryAssistantToken: String? = null

    @Volatile
    private var memoryCustomerInfo: AssistantCustomerInfo = AssistantCustomerInfo()

    private fun createEncryptedPrefs(context: Context): SharedPreferences? {
        fun build(): SharedPreferences {
            val masterKey = MasterKey.Builder(context)
                .setKeyScheme(MasterKey.KeyScheme.AES256_GCM)
                .build()
            return EncryptedSharedPreferences.create(
                context,
                VAULT_FILE,
                masterKey,
                EncryptedSharedPreferences.PrefKeyEncryptionScheme.AES256_SIV,
                EncryptedSharedPreferences.PrefValueEncryptionScheme.AES256_GCM,
            )
        }

        return try {
            build()
        } catch (_: Throwable) {
            // Attempt one clean reset of corrupted keystore preferences (e.g. after device backup restore).
            try {
                context.deleteSharedPreferences(VAULT_FILE)
                build()
            } catch (_: Throwable) {
                if (BuildConfig.DEBUG) {
                    context.getSharedPreferences("devfolio_debug_fallback_vault", Context.MODE_PRIVATE)
                } else {
                    null
                }
            }
        }
    }

    override fun getAuthToken(): String? {
        val prefs = encryptedPrefs ?: return memoryAuthToken?.takeIf { it.isNotBlank() }
        return prefs.getString(KEY_AUTH_TOKEN, null)?.takeIf { it.isNotBlank() }
    }

    override fun setAuthToken(token: String?) {
        val clean = token?.trim()?.takeIf { it.isNotBlank() }
        val prefs = encryptedPrefs
        if (prefs == null) {
            memoryAuthToken = clean
            return
        }
        prefs.edit().apply {
            if (clean == null) remove(KEY_AUTH_TOKEN) else putString(KEY_AUTH_TOKEN, clean)
        }.apply()
    }

    override fun getAssistantPublicId(): String? {
        val prefs = encryptedPrefs ?: return memoryAssistantPublicId?.takeIf { it.isNotBlank() }
        return prefs.getString(KEY_ASSISTANT_PUBLIC_ID, null)?.takeIf { it.isNotBlank() }
    }

    override fun getAssistantToken(): String? {
        val prefs = encryptedPrefs ?: return memoryAssistantToken?.takeIf { it.isNotBlank() }
        return prefs.getString(KEY_ASSISTANT_TOKEN, null)?.takeIf { it.isNotBlank() }
    }

    override fun setAssistantSession(publicId: String?, token: String?) {
        val cleanId = publicId?.trim()?.takeIf { it.isNotBlank() }
        val cleanTok = token?.trim()?.takeIf { it.isNotBlank() }
        val prefs = encryptedPrefs
        if (prefs == null) {
            memoryAssistantPublicId = if (cleanId != null && cleanTok != null) cleanId else null
            memoryAssistantToken = if (cleanId != null && cleanTok != null) cleanTok else null
            return
        }
        prefs.edit().apply {
            if (cleanId == null || cleanTok == null) {
                remove(KEY_ASSISTANT_PUBLIC_ID)
                remove(KEY_ASSISTANT_TOKEN)
            } else {
                putString(KEY_ASSISTANT_PUBLIC_ID, cleanId)
                putString(KEY_ASSISTANT_TOKEN, cleanTok)
            }
        }.apply()
    }

    override fun getAssistantCustomerInfo(): AssistantCustomerInfo {
        val prefs = encryptedPrefs ?: return memoryCustomerInfo
        return AssistantCustomerInfo(
            name = prefs.getString(KEY_CUSTOMER_NAME, "").orEmpty(),
            email = prefs.getString(KEY_CUSTOMER_EMAIL, "").orEmpty(),
            phone = prefs.getString(KEY_CUSTOMER_PHONE, "").orEmpty(),
            company = prefs.getString(KEY_CUSTOMER_COMPANY, "").orEmpty(),
            topic = prefs.getString(KEY_CUSTOMER_TOPIC, "consulting").orEmpty().ifBlank { "consulting" },
        )
    }

    override fun setAssistantCustomerInfo(info: AssistantCustomerInfo) {
        val normalized = AssistantCustomerInfo(
            name = info.name.trim(),
            email = info.email.trim(),
            phone = info.phone.trim(),
            company = info.company.trim(),
            topic = info.topic.trim().ifBlank { "consulting" },
        )
        memoryCustomerInfo = normalized
        val prefs = encryptedPrefs ?: return
        prefs.edit()
            .putString(KEY_CUSTOMER_NAME, normalized.name)
            .putString(KEY_CUSTOMER_EMAIL, normalized.email)
            .putString(KEY_CUSTOMER_PHONE, normalized.phone)
            .putString(KEY_CUSTOMER_COMPANY, normalized.company)
            .putString(KEY_CUSTOMER_TOPIC, normalized.topic)
            .apply()
    }

    override fun getApiBaseUrl(): String {
        val stored = nonSensitivePrefs.getString(KEY_API_BASE_URL, null)?.trim()
            ?: encryptedPrefs?.getString(KEY_API_BASE_URL, null)?.trim()
        val resolved = if (!stored.isNullOrBlank() && ApiUrlPolicy.isAllowed(stored)) {
            stored.trimEnd('/')
        } else {
            BuildConfig.API_BASE_URL.trimEnd('/')
        }
        // Automatically migrate legacy apex host to canonical www.shamimstack.com to avoid HTTP 301 POST-to-GET drops
        return if (resolved.equals("https://shamimstack.com/api/v1", ignoreCase = true)) {
            val canonical = "https://www.shamimstack.com/api/v1"
            nonSensitivePrefs.edit().putString(KEY_API_BASE_URL, canonical).apply()
            canonical
        } else {
            resolved
        }
    }

    override fun setApiBaseUrl(url: String): Boolean {
        val normalized = ApiUrlPolicy.normalize(url)
        if (!ApiUrlPolicy.isAllowed(normalized)) return false
        nonSensitivePrefs.edit().putString(KEY_API_BASE_URL, normalized).apply()
        return true
    }

    override fun getDarkThemePreference(): Boolean? {
        return when {
            nonSensitivePrefs.contains(KEY_DARK_THEME) -> nonSensitivePrefs.getBoolean(KEY_DARK_THEME, true)
            encryptedPrefs?.contains(KEY_DARK_THEME) == true -> encryptedPrefs.getBoolean(KEY_DARK_THEME, true)
            else -> null
        }
    }

    override fun setDarkThemePreference(isDark: Boolean) {
        nonSensitivePrefs.edit().putBoolean(KEY_DARK_THEME, isDark).apply()
    }

    override fun getThemePresetPreference(): String? =
        nonSensitivePrefs.getString(KEY_THEME_PRESET, null)?.takeIf { it.isNotBlank() }

    override fun setThemePresetPreference(preset: String) {
        nonSensitivePrefs.edit().putString(KEY_THEME_PRESET, preset.trim()).apply()
    }

    override fun getLastNotificationId(): Int =
        nonSensitivePrefs.getInt(KEY_LAST_NOTIFICATION_ID, 0).coerceAtLeast(0)

    override fun setLastNotificationId(id: Int) {
        if (id > getLastNotificationId()) {
            nonSensitivePrefs.edit().putInt(KEY_LAST_NOTIFICATION_ID, id).apply()
        }
    }

    override fun clearAuth() {
        memoryAuthToken = null
        encryptedPrefs?.edit()?.remove(KEY_AUTH_TOKEN)?.apply()
        nonSensitivePrefs.edit().remove(KEY_LAST_NOTIFICATION_ID).apply()
    }

    private companion object {
        const val VAULT_FILE = "devfolio_secure_vault"
        const val KEY_AUTH_TOKEN = "sanctum_bearer_token"
        const val KEY_ASSISTANT_PUBLIC_ID = "assistant_public_id"
        const val KEY_ASSISTANT_TOKEN = "assistant_session_token"
        const val KEY_CUSTOMER_NAME = "assistant_customer_name"
        const val KEY_CUSTOMER_EMAIL = "assistant_customer_email"
        const val KEY_CUSTOMER_PHONE = "assistant_customer_phone"
        const val KEY_CUSTOMER_COMPANY = "assistant_customer_company"
        const val KEY_CUSTOMER_TOPIC = "assistant_customer_topic"
        const val KEY_API_BASE_URL = "api_base_url"
        const val KEY_DARK_THEME = "dark_theme_pref"
        const val KEY_THEME_PRESET = "theme_preset_pref"
        const val KEY_LAST_NOTIFICATION_ID = "last_notification_id"
    }
}

class MemoryTokenVault(
    private var baseUrl: String = "http://127.0.0.1:8000/api/v1",
) : TokenVault {
    private var authToken: String? = null
    private var assistantPublicId: String? = null
    private var assistantToken: String? = null
    private var customerInfo: AssistantCustomerInfo = AssistantCustomerInfo()
    private var darkTheme: Boolean? = true
    private var themePreset: String? = null
    private var lastNotificationId: Int = 0

    override fun getAuthToken(): String? = authToken
    override fun setAuthToken(token: String?) { authToken = token?.takeIf { it.isNotBlank() } }
    override fun getAssistantPublicId(): String? = assistantPublicId
    override fun getAssistantToken(): String? = assistantToken
    override fun setAssistantSession(publicId: String?, token: String?) {
        assistantPublicId = publicId?.takeIf { it.isNotBlank() }
        assistantToken = token?.takeIf { it.isNotBlank() }
    }
    override fun getAssistantCustomerInfo(): AssistantCustomerInfo = customerInfo
    override fun setAssistantCustomerInfo(info: AssistantCustomerInfo) { customerInfo = info }
    override fun getApiBaseUrl(): String = baseUrl.trimEnd('/')
    override fun setApiBaseUrl(url: String): Boolean {
        val normalized = ApiUrlPolicy.normalize(url)
        if (!ApiUrlPolicy.isAllowed(normalized, allowDebugHttp = true)) return false
        baseUrl = normalized
        return true
    }
    override fun getDarkThemePreference(): Boolean? = darkTheme
    override fun setDarkThemePreference(isDark: Boolean) { darkTheme = isDark }
    override fun getThemePresetPreference(): String? = themePreset
    override fun setThemePresetPreference(preset: String) { themePreset = preset }
    override fun getLastNotificationId(): Int = lastNotificationId
    override fun setLastNotificationId(id: Int) { if (id > lastNotificationId) lastNotificationId = id }
    override fun clearAuth() {
        authToken = null
        lastNotificationId = 0
    }
}
