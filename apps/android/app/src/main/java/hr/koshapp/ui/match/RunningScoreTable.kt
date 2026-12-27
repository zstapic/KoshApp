package hr.koshapp.ui.match

// Pretvorba tijeka rezultata u redove tablice zapisnika. Bez Composea, pa se može testirati unit testovima.

const val ROWS_PER_BLOCK = 40

// Papirnati zapisnik ima 4 bloka (160 redova); više ih dodajemo samo ako rezultat to traži.
private const val MIN_BLOCKS = 4

// Jedan koš, s ukupnim rezultatom nakon njega
data class BasketUi(
    val sequence: Int,
    val side: TeamSide,
    val jerseyNumber: Int?,   // null ako igrač nije poznat
    val points: Int,
    val homeScore: Int,
    val awayScore: Int,
    val quarter: Int
) {
    // zbroj ekipe koja je postigla koš
    val total: Int get() = if (side == TeamSide.Home) homeScore else awayScore
}

data class QuarterScoreUi(
    val quarter: Int,
    val home: Int,
    val away: Int,
    val isFinished: Boolean = false
)

// Polje jedne ekipe u jednom redu
data class ScoreCell(
    val basket: BasketUi? = null,      // koš upisan u ovaj red (null = neoznačeno)
    val quarterEnd: Boolean = false    // zadnji zbroj ekipe na kraju neke četvrtine
)

data class ScoreRow(val total: Int, val home: ScoreCell, val away: ScoreCell)

data class RunningScoreTable(
    val blocks: List<List<ScoreRow>>,   // svaki blok ima točno ROWS_PER_BLOCK redova
    val quarters: List<QuarterScoreUi>,
    val homeTotal: Int,
    val awayTotal: Int,
    val lastTotal: Int?                 // red zadnjeg koša (null ako koševa nema)
)

fun buildRunningScoreTable(
    baskets: List<BasketUi>,
    quarters: List<QuarterScoreUi>
): RunningScoreTable {
    val ordered = baskets.sortedBy { it.sequence }
    val last = ordered.lastOrNull()
    val finished = quarters.filter { it.isFinished }.map { it.quarter }

    val homeCells = teamCells(ordered.filter { it.side == TeamSide.Home }, finished)
    val awayCells = teamCells(ordered.filter { it.side == TeamSide.Away }, finished)

    val highest = maxOf(last?.homeScore ?: 0, last?.awayScore ?: 0)
    val blockCount = maxOf(MIN_BLOCKS, (highest + ROWS_PER_BLOCK - 1) / ROWS_PER_BLOCK)
    val rows = (1..blockCount * ROWS_PER_BLOCK).map { total ->
        ScoreRow(total, homeCells[total] ?: ScoreCell(), awayCells[total] ?: ScoreCell())
    }

    return RunningScoreTable(
        blocks = rows.chunked(ROWS_PER_BLOCK),
        quarters = quarters.sortedBy { it.quarter },
        homeTotal = last?.homeScore ?: 0,
        awayTotal = last?.awayScore ?: 0,
        lastTotal = last?.total
    )
}

// Označena polja jedne ekipe, po ukupnom zbroju. Koševi moraju biti poredani po redoslijedu upisa.
private fun teamCells(baskets: List<BasketUi>, finishedQuarters: List<Int>): Map<Int, ScoreCell> {
    // Ekipa bez koša u četvrtini zadržava oznaku na prethodnom zbroju; bez ijednog koša nema oznake.
    val endTotals = finishedQuarters
        .mapNotNull { quarter -> baskets.lastOrNull { it.quarter <= quarter }?.total }
        .toSet()
    return baskets.associate { it.total to ScoreCell(it, quarterEnd = it.total in endTotals) }
}
