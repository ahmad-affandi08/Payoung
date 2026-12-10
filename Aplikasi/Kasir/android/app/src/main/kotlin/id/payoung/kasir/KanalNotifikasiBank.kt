package id.payoung.kasir

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Intent
import android.net.Uri
import android.content.pm.PackageManager
import android.provider.Settings
import io.flutter.plugin.common.BinaryMessenger
import io.flutter.plugin.common.EventChannel
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel

/**
 * Jembatan Dart ↔ [PendengarNotifikasiBank] (BR-08.9, D-355). Kanal `id.payoung.kasir/notifikasi-bank`:
 * - `CekIzin` → bool (akses notifikasi sudah diberikan)
 * - `BukaPengaturanIzin` → buka layar "Akses notifikasi" Android
 * - `AmbilAplikasiTerbaru` → [{Paket, Nama, Waktu}] aplikasi yang baru memunculkan notifikasi
 * - `AmbilDipilih` / `AturDipilih` {Paket: [..]} → aplikasi bank yang dibaca
 * - `AmbilAntrean` → notifikasi aplikasi pilihan yang masih di memori
 * - `CekTersambung` → bool pembaca benar-benar tersambung (bila terputus, sambung ulang dimulai di latar, D-391)
 * - `SambungkanUlang` → bool tersambung setelah dicoba cara paksa (±3 detik)
 * - `BukaPengaturanBaterai` → buka layar optimasi baterai Android
 * Kanal peristiwa `id.payoung.kasir/notifikasi-bank/peristiwa` mengalirkan {Paket, Judul, Teks, Waktu}.
 */
class KanalNotifikasiBank(private val aktivitas: Activity, messenger: BinaryMessenger) : MethodChannel.MethodCallHandler {
    companion object {
        const val NAMA_KANAL = "id.payoung.kasir/notifikasi-bank"
        const val NAMA_PERISTIWA = "id.payoung.kasir/notifikasi-bank/peristiwa"
    }

    private val kanal = MethodChannel(messenger, NAMA_KANAL)
    private val peristiwa = EventChannel(messenger, NAMA_PERISTIWA)

    /** Penerima yang dipasang kanal ini. Layar lama yang ditutup belakangan tidak boleh mencabut penerima layar baru. */
    private var penerimaSaya: ((Map<String, Any>) -> Unit)? = null

    init {
        kanal.setMethodCallHandler(this)
        peristiwa.setStreamHandler(object : EventChannel.StreamHandler {
            override fun onListen(arguments: Any?, sink: EventChannel.EventSink) {
                val penerima: (Map<String, Any>) -> Unit = { sink.success(it) }
                penerimaSaya = penerima
                PendengarNotifikasiBank.penerima = penerima
            }

            override fun onCancel(arguments: Any?) {
                LepasPenerima()
            }
        })
        // D-391: aplikasi dibuka (sering sesudah diperbarui) → pastikan pembaca notifikasi tersambung lagi.
        PendengarNotifikasiBank.SambungkanUlang(aktivitas)
    }

    private fun LepasPenerima() {
        if (penerimaSaya != null && PendengarNotifikasiBank.penerima === penerimaSaya) {
            PendengarNotifikasiBank.penerima = null
        }
        penerimaSaya = null
    }

    fun Tutup() {
        kanal.setMethodCallHandler(null)
        peristiwa.setStreamHandler(null)
        LepasPenerima()
    }

    private fun AmbilNamaAplikasi(paket: String): String = try {
        val pm = aktivitas.packageManager
        pm.getApplicationLabel(pm.getApplicationInfo(paket, 0)).toString()
    } catch (_: PackageManager.NameNotFoundException) {
        paket
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        when (call.method) {
            "CekIzin" -> result.success(PendengarNotifikasiBank.CekIzin(aktivitas))
            "CekTersambung" -> {
                val tersambung = PendengarNotifikasiBank.terhubung
                if (!tersambung) {
                    PendengarNotifikasiBank.SambungkanUlang(aktivitas)
                }
                result.success(tersambung)
            }
            "SambungkanUlang" -> PendengarNotifikasiBank.SambungkanUlang(aktivitas, paksa = true) { result.success(it) }
            "BukaPengaturanBaterai" -> {
                try {
                    aktivitas.startActivity(Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS))
                } catch (_: ActivityNotFoundException) {
                    aktivitas.startActivity(
                        Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:${aktivitas.packageName}")),
                    )
                }
                result.success(true)
            }
            "BukaPengaturanIzin" -> {
                aktivitas.startActivity(Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS))
                result.success(true)
            }
            "AmbilAplikasiTerbaru" -> result.success(
                PendengarNotifikasiBank.AmbilTerbaru(aktivitas).map {
                    val paket = it["Paket"] as String
                    mapOf("Paket" to paket, "Nama" to AmbilNamaAplikasi(paket), "Waktu" to it["Waktu"])
                },
            )
            "AmbilDipilih" -> result.success(
                PendengarNotifikasiBank.AmbilDipilih(aktivitas).map { mapOf("Paket" to it, "Nama" to AmbilNamaAplikasi(it)) },
            )
            "AturDipilih" -> {
                val paket = call.argument<List<String>>("Paket") ?: emptyList()
                PendengarNotifikasiBank.AturDipilih(aktivitas, paket.toSet())
                result.success(true)
            }
            "AmbilAntrean" -> result.success(PendengarNotifikasiBank.antrean.toList())
            else -> result.notImplemented()
        }
    }
}
