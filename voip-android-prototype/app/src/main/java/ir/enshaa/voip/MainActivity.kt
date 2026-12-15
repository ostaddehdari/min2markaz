package ir.enshaa.voip

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import androidx.activity.ComponentActivity
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat

/** Development client: explicit foreground service, every-minute server assignment refresh. */
class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val root = LinearLayout(this).apply { orientation=LinearLayout.VERTICAL; setPadding(32,48,32,20) }
        val message = TextView(this).apply { text="انشا — وضعیت سرویس تلفن"; textSize=18f }
        val base = EditText(this).apply { setSingleLine(); setText("https://markaz.min2.ir"); hint="آدرس HTTPS انشا" }
        val bearer = EditText(this).apply { setSingleLine(); hint="توکن گوشی (نه وب‌هوک)"; inputType=129 }
        val start = Button(this).apply { text="آماده‌باش شیفت و بررسی هر ۶۰ ثانیه" }
        val answer = Button(this).apply { text="پاسخ به تماس" }
        val decline = Button(this).apply { text="قطع تماس" }
        val stop = Button(this).apply { text="خروج از آماده‌باش" }
        root.addView(message); root.addView(base); root.addView(bearer)
        root.addView(start); root.addView(answer); root.addView(decline); root.addView(stop)
        setContentView(root)
        if (ActivityCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED)
            ActivityCompat.requestPermissions(this,arrayOf(Manifest.permission.RECORD_AUDIO),41)
        if (Build.VERSION.SDK_INT>=33 && ActivityCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS)!=PackageManager.PERMISSION_GRANTED)
            ActivityCompat.requestPermissions(this,arrayOf(Manifest.permission.POST_NOTIFICATIONS),42)
        start.setOnClickListener {
            if (!base.text.toString().startsWith("https://") || bearer.text.isBlank()) {
                message.text="آدرس HTTPS و توکن گوشی را وارد کنید"; return@setOnClickListener
            }
            if(ActivityCompat.checkSelfPermission(this,Manifest.permission.RECORD_AUDIO)!=PackageManager.PERMISSION_GRANTED){
                message.text="ابتدا اجازه دسترسی به میکروفون را تأیید کنید"; return@setOnClickListener
            }
            val action=Intent(this,VoipForegroundService::class.java).apply {
                this.action=VoipForegroundService.ACTION_START
                putExtra(VoipForegroundService.EXTRA_BASE,base.text.toString())
                putExtra(VoipForegroundService.EXTRA_BEARER,bearer.text.toString())
            }
            ContextCompat.startForegroundService(this,action)
            message.text="سرویس آماده‌باش آغاز شد؛ وضعیت را در اعلان‌های گوشی ببینید"
        }
        answer.setOnClickListener { startService(Intent(this,VoipForegroundService::class.java).apply { action=VoipForegroundService.ACTION_ANSWER }) }
        decline.setOnClickListener { startService(Intent(this,VoipForegroundService::class.java).apply { action=VoipForegroundService.ACTION_DECLINE }) }
        stop.setOnClickListener { startService(Intent(this,VoipForegroundService::class.java).apply { action=VoipForegroundService.ACTION_STOP });message.text="آماده‌باش متوقف شد" }
    }
}
