package ir.enshaa.voip

import android.content.Context
import org.linphone.core.Account
import org.linphone.core.Call
import org.linphone.core.Core
import org.linphone.core.CoreListenerStub
import org.linphone.core.Factory
import org.linphone.core.RegistrationState
import org.linphone.core.TransportType

/** Single SIP Core + single registered Account for the currently leased extension. */
class SipEngine(context: Context, private val notice: (String) -> Unit) {
    private val factory = Factory.instance()
    private val core: Core = factory.createCore(null, null, context.applicationContext)
    private var lease: Lease? = null
    private var selected: Account? = null
    private var onReady: ((Long) -> Unit)? = null

    init {
        core.addListener(object : CoreListenerStub() {
            override fun onAccountRegistrationStateChanged(
                core: Core, account: Account, state: RegistrationState, message: String
            ) {
                if (account == selected && state == RegistrationState.Ok) {
                    notice("SIP داخلی ${lease?.extension} ثبت شد")
                    lease?.let { onReady?.invoke(it.id) }
                }
                if (account == selected && state == RegistrationState.Failed) notice("ثبت SIP ناموفق بود")
            }
            override fun onCallStateChanged(core: Core, call: Call, state: Call.State, message: String) {
                when (state) {
                    Call.State.IncomingReceived -> notice("تماس ورودی: پاسخ یا رد را انتخاب کنید")
                    Call.State.Connected -> notice("تماس برقرار شد")
                    Call.State.End, Call.State.Released -> notice("تماس پایان یافت")
                    else -> Unit
                }
            }
        })
        core.start()
    }

    fun hasCall(): Boolean = core.calls.isNotEmpty()
    fun answer() { core.currentCall?.accept() }
    fun decline() { core.currentCall?.terminate() }

    fun activate(next: Lease?, ready: (Long) -> Unit) {
        if (hasCall()) { notice("حساب SIP هنگام تماس فعال تغییر نمی‌کند"); return }
        onReady = ready
        if (next?.id == lease?.id && selected != null) {
            if (selected?.state == RegistrationState.Ok) ready(next.id)
            return
        }
        // Unregister ALL previous SIP accounts; do not keep trunk credentials on device.
        core.accountList.toList().forEach { old ->
            old.findAuthInfo()?.let { core.removeAuthInfo(it) }
            core.removeAccount(old)
        }
        selected = null
        lease = next
        if (next == null) { notice("داخلی فعالی اختصاص نیافته است"); return }
        val host = next.server
        val identity = factory.createAddress("sip:${next.username}@$host")
            ?: throw IllegalArgumentException("Invalid SIP identity")
        val server = factory.createAddress("sip:$host")
            ?: throw IllegalArgumentException("Invalid SIP server")
        server.transport = when (next.transport.lowercase()) {
            "udp" -> TransportType.Udp
            "tcp" -> TransportType.Tcp
            else -> TransportType.Tls
        }
        val auth = factory.createAuthInfo(next.username, null, next.password, null, null, host, null)
        val params = core.createAccountParams()
        params.identityAddress = identity
        params.serverAddress = server
        params.isRegisterEnabled = true
        val account = core.createAccount(params)
        core.addAuthInfo(auth)
        selected = account
        core.addAccount(account)
        core.defaultAccount = account
        notice("در حال ثبت داخلی ${next.extension} ...")
    }

    fun shutdown() { if (!hasCall()) core.stop() }
}
