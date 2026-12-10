package id.payoung.kasir

import android.app.Notification
import android.content.ComponentName
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.provider.Settings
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

        /** Jeda sebelum cara paksa dipakai bila permintaan sambung ulang biasa tidak berbuah. */
        const val JEDA_PAKSA_MS = 3000L

        /**
         * Pembaca benar-benar tersambung ke sistem (D-391). Centang "Akses notifikasi" saja tidak cukup: setelah aplikasi
         * diperbarui atau prosesnya dimatikan penghemat baterai, banyak HP tidak menyambungkan pembaca kembali walau
         * centangnya tetap aktif, dan notifikasi bank berhenti terbaca tanpa tanda apa pun.
         */
        @Volatile
        var terhubung = false
            private set

        /** Penerima di sisi Flutter (null saat aplikasi tidak terbuka). Selalu dipanggil di thread utama. */
        var penerima: ((Map<String, Any>) -> Unit)? = null

        /** Notifikasi aplikasi pilihan terakhir di memori, untuk Flutter yang baru tersambung. */
        val antrean = ArrayDeque<Map<String, Any>>()

        private fun Komponen(konteks: Context) = ComponentName(konteks, PendengarNotifikasiBank::class.java)

        /** Akses notifikasi untuk aplikasi ini dicentang di pengaturan Android. */
        fun CekIzin(konteks: Context): Boolean =
            Settings.Secure.getString(konteks.contentResolver, "enabled_notification_listeners")
                ?.split(':')
                ?.any { ComponentName.unflattenFromString(it)?.packageName == konteks.packageName } == true

        private fun MintaRebind(konteks: Context) {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.N) {
                try {
                    requestRebind(Komponen(konteks))
                } catch (_: Throwable) {
                }
            }
        }

        /** Cara paksa: komponen dimatikan lalu dinyalakan, sistem melepas lalu memasang ulang pembaca. */
        private fun AlihkanKomponen(konteks: Context) {
            val pm = konteks.packageManager
            val komponen = Komponen(konteks)
            try {
                pm.setComponentEnabledSetting(komponen, PackageManager.COMPONENT_ENABLED_STATE_DISABLED, PackageManager.DONT_KILL_APP)
                pm.setComponentEnabledSetting(komponen, PackageManager.COMPONENT_ENABLED_STATE_ENABLED, PackageManager.DONT_KILL_APP)
            } catch (_: Throwable) {
            }
            MintaRebind(konteks)
        }

        /**
         * Sambungkan ulang bila izin ada tetapi pembaca terputus (D-391). [paksa] = langsung cara paksa (tombol
         * "Sambungkan ulang"); tanpa [paksa] minta sambung ulang biasa dulu, cara paksa baru dipakai setelah
         * [JEDA_PAKSA_MS] bila masih terputus. [selesai] dipanggil di thread utama dengan status tersambung terakhir.
         */
        fun SambungkanUlang(konteks: Context, paksa: Boolean = false, selesai: ((Boolean) -> Unit)? = null) {
            val aplikasi = konteks.applicationContext
            val utama = Handler(Looper.getMainLooper())
            if (terhubung || !CekIzin(aplikasi)) {
                utama.post { selesai?.invoke(terhubung) }
                return
            }
            if (paksa) AlihkanKomponen(aplikasi) else MintaRebind(aplikasi)
            utama.postDelayed({
                if (!terhubung && !paksa && CekIzin(aplikasi)) {
                    AlihkanKomponen(aplikasi)
                }
                selesai?.invoke(terhubung)
            }, JEDA_PAKSA_MS)
        }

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

    override fun onListenerConnected() {
        terhubung = true
    }

    /** Sistem melepas pembaca (proses dimatikan, aplikasi diperbarui): langsung minta disambungkan lagi. */
    override fun onListenerDisconnected() {
        terhubung = false
        MintaRebind(this)
    }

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
