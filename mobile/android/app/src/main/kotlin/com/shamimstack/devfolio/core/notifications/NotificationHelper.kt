package com.shamimstack.devfolio.core.notifications

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.job.JobInfo
import android.app.job.JobScheduler
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import com.shamimstack.devfolio.MainActivity
import com.shamimstack.devfolio.R
import com.shamimstack.devfolio.core.model.UserNotificationDto

object NotificationHelper {
    const val CHANNEL_LIVE_CHAT = "shamim_live_chat"
    const val CHANNEL_ALERTS = "shamim_alerts"
    const val CHANNEL_GENERAL = "shamim_general"

    const val EXTRA_NOTIFICATION_ID = "extra_notification_id"
    const val EXTRA_WORKSPACE_SECTION = "extra_workspace_section"
    const val EXTRA_CONVERSATION_PUBLIC_ID = "extra_conversation_public_id"
    const val EXTRA_TARGET_TAB = "extra_target_tab"

    private const val SYNC_JOB_ID = 4301
    private const val SYNC_INTERVAL_MS = 15L * 60L * 1000L

    fun ensureChannels(context: Context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as? NotificationManager ?: return

        val chatChannel = NotificationChannel(
            CHANNEL_LIVE_CHAT,
            "Live Chat & Support",
            NotificationManager.IMPORTANCE_HIGH,
        ).apply {
            description = "Instant heads-up alerts for live visitor messages, member joins, handoffs, and Admin replies."
            enableVibration(true)
            enableLights(true)
        }

        val alertsChannel = NotificationChannel(
            CHANNEL_ALERTS,
            "Hiring, Orders & Reviews",
            NotificationManager.IMPORTANCE_HIGH,
        ).apply {
            description = "Real-time notifications for new role inquiries, paid orders, and verified client reviews."
            enableVibration(true)
        }

        val generalChannel = NotificationChannel(
            CHANNEL_GENERAL,
            "General Updates",
            NotificationManager.IMPORTANCE_DEFAULT,
        ).apply {
            description = "Account and platform updates."
        }

        manager.createNotificationChannels(listOf(chatChannel, alertsChannel, generalChannel))
    }

    fun hasNotificationPermission(context: Context): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) ==
                PackageManager.PERMISSION_GRANTED
        } else {
            true
        }
    }

    fun showPushNotification(context: Context, item: UserNotificationDto) {
        if (!hasNotificationPermission(context)) return
        ensureChannels(context)

        val channelId = when (item.type) {
            "chat_message", "member_chat_joined", "human_handoff", "admin_reply" -> CHANNEL_LIVE_CHAT
            "new_inquiry", "new_order", "new_review", "payment_verified" -> CHANNEL_ALERTS
            else -> CHANNEL_GENERAL
        }

        val tapIntent = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
            putExtra(EXTRA_NOTIFICATION_ID, item.id)
            item.payloadString("workspace_section")?.let { putExtra(EXTRA_WORKSPACE_SECTION, it) }
            item.payloadString("conversation_public_id")?.let { putExtra(EXTRA_CONVERSATION_PUBLIC_ID, it) }
            item.payloadString("target_tab")?.let { putExtra(EXTRA_TARGET_TAB, it) }
        }

        val pendingFlags = PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        val pendingIntent = PendingIntent.getActivity(context, item.id.coerceAtLeast(1), tapIntent, pendingFlags)

        val priority = when {
            item.severity == "urgent" || channelId == CHANNEL_LIVE_CHAT -> NotificationCompat.PRIORITY_HIGH
            channelId == CHANNEL_ALERTS -> NotificationCompat.PRIORITY_HIGH
            else -> NotificationCompat.PRIORITY_DEFAULT
        }

        val category = if (channelId == CHANNEL_LIVE_CHAT) {
            NotificationCompat.CATEGORY_MESSAGE
        } else {
            NotificationCompat.CATEGORY_STATUS
        }

        val notification = NotificationCompat.Builder(context, channelId)
            .setSmallIcon(R.drawable.ic_stat_notification)
            .setContentTitle(item.title.ifBlank { "ShamimStack Alert" })
            .setContentText(item.body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(item.body))
            .setPriority(priority)
            .setCategory(category)
            .setVisibility(NotificationCompat.VISIBILITY_PUBLIC)
            .setDefaults(NotificationCompat.DEFAULT_SOUND or NotificationCompat.DEFAULT_LIGHTS)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)
            .build()

        try {
            NotificationManagerCompat.from(context).notify(item.id.coerceAtLeast(1000), notification)
        } catch (_: SecurityException) {
            // Ignored if permission was revoked at runtime
        }
    }

    fun scheduleBackgroundSync(context: Context) {
        val scheduler = context.applicationContext.getSystemService(Context.JOB_SCHEDULER_SERVICE) as? JobScheduler
            ?: return
        if (scheduler.getPendingJob(SYNC_JOB_ID) != null) return

        val component = ComponentName(context.applicationContext, NotificationSyncJobService::class.java)
        val jobInfo = JobInfo.Builder(SYNC_JOB_ID, component)
            .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
            .setPeriodic(SYNC_INTERVAL_MS)
            .build()

        try {
            scheduler.schedule(jobInfo)
        } catch (_: Throwable) {
            // Ignore scheduler limits on restricted ROMs
        }
    }

    fun cancelBackgroundSync(context: Context) {
        val scheduler = context.applicationContext.getSystemService(Context.JOB_SCHEDULER_SERVICE) as? JobScheduler
            ?: return
        scheduler.cancel(SYNC_JOB_ID)
    }
}
