package hr.koshapp.ui.match

import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.graphics.Color

data class MatchPalette(
    val background: Color,
    val panel: Color,            // klupe, kućice rezultata
    val names: Color,            // okvir s nazivima ekipa
    val button: Color,
    val buttonAlt: Color,        // "Završi četvrtinu"
    val buttonText: Color,
    val text: Color,
    val line: Color,             // T-crte, razdjelnik klupe
    val slotBackground: Color,   // kućice timeouta, HCC, prekršaja
    val slotBorder: Color,
    val cross: Color,            // prekrižen prekršaj
    val home: Color,
    val away: Color,
    val circleBorder: Color,
    val circleBorderFactor: Float,
    val courtNameBackground: Color,
    val courtNameText: Color,
    val courtAlpha: Float,
    val bonus: Color
)

// Svijetla tema
val LightPalette = MatchPalette(
    background = Color(0xFFFFFFFF),
    panel = Color(0xFFDADADA),
    names = Color(0xFFBDBDBD),
    button = Color(0xFF8E8E8E),
    buttonAlt = Color(0xFFDADADA),
    buttonText = Color.Black,
    text = Color.Black,
    line = Color.Black,
    slotBackground = Color(0xFFE6E6E6),
    slotBorder = Color(0xFF555555),
    cross = Color.Red,
    home = Color(0xFF4C7DFF),
    away = Color(0xFFE82020),
    circleBorder = Color.Black,
    circleBorderFactor = 0.07f,
    courtNameBackground = Color(0xCCFFFFFF),
    courtNameText = Color.Black,
    courtAlpha = 1f,
    bonus = Color(0xFFE67E00)
)

// Tamna tema
val DarkPalette = MatchPalette(
    background = Color(0xFF161B22),
    panel = Color(0xFF21262D),
    names = Color(0xFF2B313A),
    button = Color(0xFF30363D),
    buttonAlt = Color(0xFF3D444D),
    buttonText = Color(0xFFE6EDF3),
    text = Color(0xFFE6EDF3),
    line = Color(0xFF8B949E),
    slotBackground = Color(0xFF30363D),
    slotBorder = Color(0xFF8B949E),
    cross = Color(0xFFFF6B6B),
    home = Color(0xFF5B8CFF),
    away = Color(0xFFF05454),
    circleBorder = Color.White,
    circleBorderFactor = 0.04f,
    courtNameBackground = Color(0xCC000000),
    courtNameText = Color.White,
    courtAlpha = 0.85f,
    bonus = Color(0xFFFFA726)
)

val LocalMatchPalette = staticCompositionLocalOf { LightPalette }