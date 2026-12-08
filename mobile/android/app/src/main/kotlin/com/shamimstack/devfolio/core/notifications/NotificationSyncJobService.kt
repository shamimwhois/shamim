package com.shamimstack.devfolio.core.notifications

import android.app.job.JobParameters
import android.app.job.JobService
import com.shamimstack.devfolio.core.network.ApiResult
import com.shamimstack.devfolio.core.network.DevFolioClient
import com.shamimstack.devfolio.core.security.EncryptedTokenVault
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.launch

/**
 * Lightweight native Android JobService for periodic background push notification sync.
 * Uses Android's built-in JobScheduler (API 26+) so zero high-risk permissions
 * (no RECEIVE_BOOT_COMPLETED, no FOREGROUND_SERVICE, no WAKE_LOCK) are required.
 */
class NotificationSyncJobService : JobService() {
    private val serviceScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    private var activeJob: Job? = null

    override fun onStartJob(params: JobParameters?): Boolean {
        if (params == null) return false
        activeJob?.cancel()
        activeJob = serviceScope.launch {
            var needsReschedule = false
            try {
                val vault = EncryptedTokenVault(applicationContext)
                if (!vault.getAuthToken().isNullOrBlank()) {
                    val client = DevFolioClient(vault)
                    val afterId = vault.getLastNotificationId()
                    when (val res = client.getNotifications(afterId = afterId, unreadOnly = true, limit = 10)) {
                        is ApiResult.Success -> {
                            if (res.data.latestId > afterId) {
                                vault.setLastNotificationId(res.data.latestId)
                            }
                            if (afterId > 0) {
                                res.data.data.reversed().take(5).forEach { notif ->
                                    NotificationHelper.showPushNotification(applicationContext, notif)
                                }
                            }
                        }
                        is ApiResult.Failure -> {
                            needsReschedule = res.statusCode !in 401..403
                        }
                    }
                }
            } catch (_: Throwable) {
                needsReschedule = false
            } finally {
                jobFinished(params, needsReschedule)
            }
        }
        return true
    }

    override fun onStopJob(params: JobParameters?): Boolean {
        activeJob?.cancel()
        return true
    }

    override fun onDestroy() {
        serviceScope.cancel()
        super.onDestroy()
    }
}
