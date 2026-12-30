package hr.koshapp.ui.match

// Prikaz ekrana utakmice. Svi prikazi čitaju isti MatchUiState.
// Novi prikaz = nova vrijednost ovdje, novi composable i jedna grana u MatchRoute.
enum class MatchViewMode {
    Modern,
    Classic;

    // sljedeći prikaz po redu (nakon zadnjeg opet prvi)
    fun next(): MatchViewMode = values()[(ordinal + 1) % values().size]
}