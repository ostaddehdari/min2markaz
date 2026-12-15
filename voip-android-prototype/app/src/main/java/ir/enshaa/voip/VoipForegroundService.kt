package ir.enshaa.voip

import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Intent
import android.content.pm.ServiceInfo
import android.os.Build
import android.os.IBinder
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.cancel
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

/**
 * Experimental persistent foreground SIP polling. Not a fully certified Android Telecom receiver.
 * A foreground-start is initiated only from the visible activity after microphone permission.
 * The device credential is deliberately never saved to unencrypted preferences or disk.
 */
class VoipForegroundService : Service() {
    companion object {
        const val ACTION_START = "ir.enshaa.voip.START"
        const val ACTION_STOP = "ir.enshaa.voip.STOP"
        const val ACTION_ANSWER = "ir.enshaa.voip.ANSWER"
        const val ACTION_DECLINE = "ir.enshaa.voip.DECLINE"
        const val EXTRA_BASE = "base"
        const val EXTRA_BEARER = "bearer"
        private const val CHANNEL_ID = "ensha_phone_standby"
        private const val NOTIFICATION_ID = 412
    }

    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main)
    private var poll: Job? = null
    private val sipLazy = lazy { SipEngine(this) { updateNotification(it) } }
    private val sip by sipLazy

    override fun onCreate() {
        super.onCreate()
        val manager = getSystemService(NotificationManager::class.java)
        manager.createNotificationChannel(NotificationChannel(CHANNEL_ID, "انشا: تماس تلفنی", NotificationManager.IMPORTANCE_HIGH))
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        when (intent?.action) {
            ACTION_STOP -> { stopSelf(); return START_NOT_STICKY }
            ACTION_ANSWER -> { sip.answer(); return START_NOT_STICKY }
            ACTION_DECLINE -> { sip.decline(); return START_NOT_STICKY }
            ACTION_START -> {
                val base = intent.getStringExtra(EXTRA_BASE) ?: return START_NOT_STICKY
                val bearer = intent.getStringExtra(EXTRA_BEARER) ?: return START_NOT_STICKY
                if (!base.startsWith("https://") || bearer.isBlank()) return START_NOT_STICKY
                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
                    startForeground(NOTIFICATION_ID, notification("در حال اتصال به انشا"), ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE)
                } else startForeground(NOTIFICATION_ID, notification("در حال اتصال به انشا"))
                poll?.cancel()
                val api = AssignmentApi(base, bearer)
                poll = scope.launch {
                    while (isActive) {
                        try {
                            val status = api.getStatus()
                            sip.activate(status.lease) { leaseId ->
                                scope.launch { runCatching { api.signalRegistered(leaseId) } }
                            }
                            if (status.lease == null) updateNotification(
                                if (status.standby) "شیفت فعال است؛ در انتظار داخلی آزاد" else "فعلاً نوبت تلفنی فعالی ندارید"
                            )
                        } catch (e: Exception) {
                            if (e is IllegalStateException &&
                                (e.message?.contains("HTTP 401") == true || e.message?.contains("HTTP 403") == true)) {
                                // A revoked device credential must not keep the assigned account registered.
                                sip.activate(null) { }
                                updateNotification("دسترسی گوشی لغو شد؛ دوباره از مرکز مجوز بگیرید")
                                stopSelf()
                                break
                            }
                            // Keep the current account during transient network interruptions; retry.
                            updateNotification("ارتباط با انشا قطع است؛ تلاش مجدد تا یک دقیقه")
                        }
                        delay(60_000L)
                    }
                }
                return START_NOT_STICKY
            }
        }
        return START_NOT_STICKY
    }

    private fun notification(message: String): Notification {
        val open = Intent(this, MainActivity::class.java)
        val pending = PendingIntent.getActivity(this, 1, open, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        return Notification.Builder(this, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.stat_sys_phone_call)
            .setContentTitle("انشا — مرکز مشاوره تلفنی")
            .setContentText(message)
            .setOngoing(true)
            .setContentIntent(pending)
            .build()
    }

    private fun updateNotification(message: String) {
        getSystemService(NotificationManager::class.java)?.notify(NOTIFICATION_ID, notification(message))
    }

    override fun onDestroy() {
        poll?.cancel()
        scope.cancel()
        if (sipLazy.isInitialized()) runCatching { sip.shutdown() }
        super.onDestroy()
    }
    override fun onBind(intent: Intent?): IBinder? = null
}
