package com.shamimstack.devfolio.core.security

import android.content.Context
import android.content.SharedPreferences
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import com.shamimstack.devfolio.BuildConfig
import java.net.URI
import java.nio.charset.StandardCharsets
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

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

/**
 * Hardware-backed secret vault built directly on Android's native AndroidKeyStore
 * (AES-256-GCM with unique 96-bit random IV per encrypted value).
 * Zero deprecated third-party crypto/protobuf SDKs required on API 26+.
 */
class EncryptedTokenVault(context: Context) : TokenVault {
    private val appContext = context.applicationContext
    private val secretPrefs: SharedPreferences =
        appContext.getSharedPreferences(VAULT_FILE, Context.MODE_PRIVATE)
    private val nonSensitivePrefs: SharedPreferences =
        appContext.getSharedPreferences("devfolio_ui_prefs", Context.MODE_PRIVATE)

    @Volatile
    private var memoryAuthToken: String? = null

    @Volatile
    private var memoryAssistantPublicId: String? = null

    @Volatile
    private var memoryAssistantToken: String? = null

    @Volatile
    private var memoryCustomerInfo: AssistantCustomerInfo = AssistantCustomerInfo()

    private fun getOrCreateKey(): SecretKey? {
        return try {
            val ks = KeyStore.getInstance(ANDROID_KEYSTORE).apply { load(null) }
            val existing = ks.getKey(KEY_ALIAS, null) as? SecretKey
            if (existing != null) return existing

            val keyGen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, ANDROID_KEYSTORE)
            val spec = KeyGenParameterSpec.Builder(
                KEY_ALIAS,
                KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT,
            )
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .setKeySize(256)
                .setRandomizedEncryptionRequired(true)
                .build()
            keyGen.init(spec)
            keyGen.generateKey()
        } catch (_: Throwable) {
            null
        }
    }

    private fun encryptValue(plain: String): String? {
        val key = getOrCreateKey() ?: return null
        return try {
            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.ENCRYPT_MODE, key)
            val iv = cipher.iv
            val cipherBytes = cipher.doFinal(plain.toByteArray(StandardCharsets.UTF_8))
            val combined = ByteArray(iv.size + cipherBytes.size)
            System.arraycopy(iv, 0, combined, 0, iv.size)
            System.arraycopy(cipherBytes, 0, combined, iv.size, cipherBytes.size)
            CIPHER_PREFIX + Base64.encodeToString(combined, Base64.NO_WRAP)
        } catch (_: Throwable) {
            null
        }
    }

    private fun decryptValue(stored: String?): String? {
        if (stored.isNullOrBlank() || !stored.startsWith(CIPHER_PREFIX)) return null
        val key = getOrCreateKey() ?: return null
        return try {
            val combined = Base64.decode(stored.removePrefix(CIPHER_PREFIX), Base64.NO_WRAP)
            if (combined.size <= GCM_IV_LEN) return null
            val iv = combined.copyOfRange(0, GCM_IV_LEN)
            val cipherBytes = combined.copyOfRange(GCM_IV_LEN, combined.size)
            val cipher = Cipher.getInstance(TRANSFORMATION)
            cipher.init(Cipher.DECRYPT_MODE, key, GCMParameterSpec(GCM_TAG_BITS, iv))
            String(cipher.doFinal(cipherBytes), StandardCharsets.UTF_8)
        } catch (_: Throwable) {
            null
        }
    }

    private fun readSecret(key: String): String? {
        val raw = secretPrefs.getString(key, null) ?: return null
        return decryptValue(raw)?.takeIf { it.isNotBlank() }
    }

    private fun writeSecret(key: String, value: String?): Boolean {
        val clean = value?.trim()?.takeIf { it.isNotBlank() }
        if (clean == null) {
            secretPrefs.edit().remove(key).apply()
            return true
        }
        val encrypted = encryptValue(clean) ?: return false
        secretPrefs.edit().putString(key, encrypted).apply()
        return true
    }

    override fun getAuthToken(): String? {
        return memoryAuthToken?.takeIf { it.isNotBlank() } ?: readSecret(KEY_AUTH_TOKEN)
    }

    override fun setAuthToken(token: String?) {
        val clean = token?.trim()?.takeIf { it.isNotBlank() }
        memoryAuthToken = clean
        if (!writeSecret(KEY_AUTH_TOKEN, clean) && clean == null) {
            secretPrefs.edit().remove(KEY_AUTH_TOKEN).apply()
        }
    }

    override fun getAssistantPublicId(): String? {
        return memoryAssistantPublicId?.takeIf { it.isNotBlank() } ?: readSecret(KEY_ASSISTANT_PUBLIC_ID)
    }

    override fun getAssistantToken(): String? {
        return memoryAssistantToken?.takeIf { it.isNotBlank() } ?: readSecret(KEY_ASSISTANT_TOKEN)
    }

    override fun setAssistantSession(publicId: String?, token: String?) {
        val cleanId = publicId?.trim()?.takeIf { it.isNotBlank() }
        val cleanTok = token?.trim()?.takeIf { it.isNotBlank() }
        if (cleanId == null || cleanTok == null) {
            memoryAssistantPublicId = null
            memoryAssistantToken = null
            secretPrefs.edit()
                .remove(KEY_ASSISTANT_PUBLIC_ID)
                .remove(KEY_ASSISTANT_TOKEN)
                .apply()
        } else {
            memoryAssistantPublicId = cleanId
            memoryAssistantToken = cleanTok
            writeSecret(KEY_ASSISTANT_PUBLIC_ID, cleanId)
            writeSecret(KEY_ASSISTANT_TOKEN, cleanTok)
        }
    }

    override fun getAssistantCustomerInfo(): AssistantCustomerInfo {
        val name = readSecret(KEY_CUSTOMER_NAME) ?: memoryCustomerInfo.name
        val email = readSecret(KEY_CUSTOMER_EMAIL) ?: memoryCustomerInfo.email
        val phone = readSecret(KEY_CUSTOMER_PHONE) ?: memoryCustomerInfo.phone
        val company = readSecret(KEY_CUSTOMER_COMPANY) ?: memoryCustomerInfo.company
        val topic = (readSecret(KEY_CUSTOMER_TOPIC) ?: memoryCustomerInfo.topic).ifBlank { "consulting" }
        return AssistantCustomerInfo(
            name = name,
            email = email,
            phone = phone,
            company = company,
            topic = topic,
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
        writeSecret(KEY_CUSTOMER_NAME, normalized.name)
        writeSecret(KEY_CUSTOMER_EMAIL, normalized.email)
        writeSecret(KEY_CUSTOMER_PHONE, normalized.phone)
        writeSecret(KEY_CUSTOMER_COMPANY, normalized.company)
        writeSecret(KEY_CUSTOMER_TOPIC, normalized.topic)
    }

    override fun getApiBaseUrl(): String {
        val stored = nonSensitivePrefs.getString(KEY_API_BASE_URL, null)?.trim()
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
        return if (nonSensitivePrefs.contains(KEY_DARK_THEME)) {
            nonSensitivePrefs.getBoolean(KEY_DARK_THEME, true)
        } else {
            null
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
        secretPrefs.edit().remove(KEY_AUTH_TOKEN).apply()
        nonSensitivePrefs.edit().remove(KEY_LAST_NOTIFICATION_ID).apply()
    }

    private companion object {
        const val ANDROID_KEYSTORE = "AndroidKeyStore"
        const val KEY_ALIAS = "shamimstack_vault_aes256_gcm_v1"
        const val TRANSFORMATION = "AES/GCM/NoPadding"
        const val CIPHER_PREFIX = "gcm1:"
        const val GCM_IV_LEN = 12
        const val GCM_TAG_BITS = 128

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
