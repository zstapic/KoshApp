package hr.koshapp.data.local

import android.content.Context
import hr.koshapp.ui.match.MatchViewMode

// Pamti odabrani prikaz ekrana utakmice na uređaju (preživi zatvaranje aplikacije).
class MatchViewModeStorage(context: Context) {

    private val prefs = context.getSharedPreferences("koshapp_settings", Context.MODE_PRIVATE)

    fun saveViewMode(mode: MatchViewMode) = prefs.edit().putString(KEY_VIEW_MODE, mode.name).apply()

    // Moderni prikaz je zadani, i ako je spremljena nepoznata vrijednost.
    fun getViewMode(): MatchViewMode =
        MatchViewMode.entries.firstOrNull { it.name == prefs.getString(KEY_VIEW_MODE, null) } ?: MatchViewMode.Modern

    private companion object {
        const val KEY_VIEW_MODE = "match_view_mode"
    }
}