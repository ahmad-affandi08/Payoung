package id.payoung.kasir

import android.app.Activity
import android.content.Intent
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
 * Kanal peristiwa `id.payoung.kasir/notifikasi-bank/peristiwa` mengalirkan {Paket, Judul, Teks, Waktu}.
 */
class KanalNotifikasiBank(private val aktivitas: Activity, messenger: BinaryMessenger) : MethodChannel.MethodCallHandler {
    companion object {
        const val NAMA_KANAL = "id.payoung.kasir/notifikasi-bank"
        const val NAMA_PERISTIWA = "id.payoung.kasir/notifikasi-bank/peristiwa"
    }

    private val kanal = MethodChannel(messenger, NAMA_KANAL)
    private val peristiwa = EventChannel(messenger, NAMA_PERISTIWA)

    init {
        kanal.setMethodCallHandler(this)
        peristiwa.setStreamHandler(object : EventChannel.StreamHandler {
            override fun onListen(arguments: Any?, sink: EventChannel.EventSink) {
                PendengarNotifikasiBank.penerima = { sink.success(it) }
            }

            override fun onCancel(arguments: Any?) {
                PendengarNotifikasiBank.penerima = null
            }
        })
    }

    fun Tutup() {
        kanal.setMethodCallHandler(null)
        peristiwa.setStreamHandler(null)
        PendengarNotifikasiBank.penerima = null
    }

    private fun AmbilNamaAplikasi(paket: String): String = try {
        val pm = aktivitas.packageManager
        pm.getApplicationLabel(pm.getApplicationInfo(paket, 0)).toString()
    } catch (_: PackageManager.NameNotFoundException) {
        paket
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        when (call.method) {
            "CekIzin" -> result.success(
                Settings.Secure.getString(aktivitas.contentResolver, "enabled_notification_listeners")
                    ?.split(':')
                    ?.any { it.substringBefore('/') == aktivitas.packageName } == true,
            )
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
