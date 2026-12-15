package ir.enshaa.voip

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

/** Prototype: device bearer from Ensha centre VoIP panel; never persist it in plain text. */
data class Lease(
    val id: Long, val extension: String, val server: String,
    val username: String, val password: String, val transport: String
)

data class AssignmentStatus(val lease: Lease?, val standby: Boolean)

class AssignmentApi(private val base: String, private val bearer: String) {
    private suspend fun exchange(path: String, method: String, json: JSONObject? = null): JSONObject =
        withContext(Dispatchers.IO) {
            val conn = URL(base.trimEnd('/') + path).openConnection() as HttpURLConnection
            try {
                conn.requestMethod = method
                conn.setRequestProperty("Authorization", "Bearer $bearer")
                conn.setRequestProperty("Accept", "application/json")
                conn.setRequestProperty("Cache-Control", "no-store")
                conn.connectTimeout = 4000
                conn.readTimeout = 4000
                if (json != null) {
                    conn.doOutput = true
                    conn.setRequestProperty("Content-Type", "application/json")
                    conn.outputStream.use { it.write(json.toString().toByteArray(Charsets.UTF_8)) }
                }
                val status = conn.responseCode
                if (status !in 200..299) throw IllegalStateException("Assignment API HTTP $status")
                JSONObject(conn.inputStream.bufferedReader().use { it.readText() })
            } finally { conn.disconnect() }
        }

    suspend fun getStatus(): AssignmentStatus {
        val data = exchange("/api/voip/me/assignment", "GET")
        if (!data.optBoolean("active", false)) return AssignmentStatus(null, data.optBoolean("standby", false))
        val lease = Lease(
            data.getLong("lease_id"), data.getString("extension"), data.getString("sip_host"),
            data.getString("sip_username"), data.getString("sip_password"), data.optString("transport", "tls")
        )
        return AssignmentStatus(lease, true)
    }

    suspend fun getActive(): Lease? = getStatus().lease

    suspend fun signalRegistered(leaseId: Long) {
        exchange("/api/voip/me/ready", "POST", JSONObject().put("lease_id", leaseId))
    }
}
