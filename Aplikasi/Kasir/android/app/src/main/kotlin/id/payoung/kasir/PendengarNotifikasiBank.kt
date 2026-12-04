package id.payoung.kasir

import android.app.Notification
import android.content.Context
import android.os.Handler
import android.os.Looper
import android.service.notification.NotificationListenerService
import android.service.notification.StatusBarNotification
import org.json.JSONArray
import org.json.JSONObject

/**
 * Pembaca notifikasi aplikasi bank untuk deteksi dana masuk QRIS statis (BR-08.9, D-355). Aktif setelah pemilik
 * memberi izin "Akses notifikasi" di pengaturan Android. Hanya notifikasi dari aplikasi yang dipilih di Pengaturan
 * kasir yang teksnya diteruskan ke Dart; aplikasi lain hanya dicatat nama paketnya agar bisa dipilih. Tidak ada teks
 * notifikasi yang disimpan di perangkat atau dikirim ke server.
 */
class PendengarNotifikasiBank : NotificationListenerService() {
    companion object {
        private const val PREFERENSI = "notifikasi_bank"
        private const val KUNCI_DIPILIH = "dipilih"
        private const val KUNCI_TERBARU = "terbaru"
        private const val MAKS_TERBARU = 15
        private const val MAKS_ANTREAN = 20

        /** Penerima di sisi Flutter (null saat aplikasi tidak terbuka). Selalu dipanggil di thread utama. */
        var penerima: ((Map<String, Any>) -> Unit)? = null

        /** Notifikasi aplikasi pilihan terakhir di memori, untuk Flutter yang baru tersambung. */
        val antrean = ArrayDeque<Map<String, Any>>()

        fun AmbilDipilih(konteks: Context): Set<String> =
            konteks.getSharedPreferences(PREFERENSI, Context.MODE_PRIVATE).getStringSet(KUNCI_DIPILIH, emptySet())
                ?.toSet() ?: emptySet()

        fun AturDipilih(konteks: Context, paket: Set<String>) {
            konteks.getSharedPreferences(PREFERENSI, Context.MODE_PRIVATE).edit().putStringSet(KUNCI_DIPILIH, paket).apply()
        }

        /** Aplikasi yang baru-baru ini memunculkan notifikasi: [{Paket, Waktu}], terbaru di depan. */
        fun AmbilTerbaru(konteks: Context): List<Map<String, Any>> {
            val mentah = konteks.getSharedPreferences(PREFERENSI, Context.MODE_PRIVATE).getString(KUNCI_TERBARU, "[]")
            val larik = JSONArray(mentah)
            return (0 until larik.length()).map {
                val o = larik.getJSONObject(it)
                mapOf("Paket" to o.getString("Paket"), "Waktu" to o.getLong("Waktu"))
            }
        }

        private fun CatatTerbaru(konteks: Context, paket: String, waktu: Long) {
            val sisa = AmbilTerbaru(konteks).filter { it["Paket"] != paket }.take(MAKS_TERBARU - 1)
            val larik = JSONArray()
            larik.put(JSONObject().put("Paket", paket).put("Waktu", waktu))
            sisa.forEach { larik.put(JSONObject().put("Paket", it["Paket"]).put("Waktu", it["Waktu"])) }
            konteks.getSharedPreferences(PREFERENSI, Context.MODE_PRIVATE).edit().putString(KUNCI_TERBARU, larik.toString()).apply()
        }
    }

    private val utama = Handler(Looper.getMainLooper())

    override fun onNotificationPosted(sbn: StatusBarNotification) {
        val notifikasi = sbn.notification ?: return
        if (sbn.packageName == packageName || notifikasi.flags and Notification.FLAG_GROUP_SUMMARY != 0) {
            return
        }
        CatatTerbaru(this, sbn.packageName, sbn.postTime)
        if (sbn.packageName !in AmbilDipilih(this)) {
            return
        }
        val ekstra = notifikasi.extras
        val teks = ekstra.getCharSequence(Notification.EXTRA_BIG_TEXT) ?: ekstra.getCharSequence(Notification.EXTRA_TEXT)
        val peristiwa = mapOf<String, Any>(
            "Paket" to sbn.packageName,
            "Judul" to (ekstra.getCharSequence(Notification.EXTRA_TITLE)?.toString() ?: ""),
            "Teks" to (teks?.toString() ?: ""),
            "Waktu" to sbn.postTime,
        )
        utama.post {
            antrean.addLast(peristiwa)
            while (antrean.size > MAKS_ANTREAN) {
                antrean.removeFirst()
            }
            penerima?.invoke(peristiwa)
        }
    }
}
