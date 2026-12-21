package hr.koshapp.ui.match

import com.google.gson.Gson
import hr.koshapp.data.model.MatchStateResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class RunningScoreTableTest {

    private data class Shot(val side: TeamSide, val points: Int, val quarter: Int = 1, val jersey: Int? = 4)

    private fun home(points: Int, quarter: Int = 1, jersey: Int? = 4) = Shot(TeamSide.Home, points, quarter, jersey)
    private fun away(points: Int, quarter: Int = 1, jersey: Int? = 7) = Shot(TeamSide.Away, points, quarter, jersey)

    private fun baskets(vararg shots: Shot): List<BasketUi> {
        var home = 0
        var away = 0
        return shots.mapIndexed { i, s ->
            if (s.side == TeamSide.Home) home += s.points else away += s.points
            BasketUi(i + 1, s.side, s.jersey, s.points, home, away, s.quarter)
        }
    }

    private fun finished(vararg quarters: Int) = quarters.map { QuarterScoreUi(it, 0, 0, isFinished = true) }

    private fun RunningScoreTable.row(total: Int) = blocks.flatten().first { it.total == total }

    private fun RunningScoreTable.ends(side: TeamSide) = blocks.flatten()
        .filter { (if (side == TeamSide.Home) it.home else it.away).quarterEnd }
        .map { it.total }

    @Test
    fun `kosevi za 1, 2 i 3 upisuju se kod novog zbroja`() {
        val table = buildRunningScoreTable(baskets(home(1), home(2, jersey = 5), home(3, jersey = 6)), emptyList())

        assertEquals(1, table.row(1).home.basket?.points)
        assertNull(table.row(2).home.basket)
        assertEquals(2, table.row(3).home.basket?.points)
        assertEquals(5, table.row(3).home.basket?.jerseyNumber)
        assertNull(table.row(4).home.basket)
        assertNull(table.row(5).home.basket)
        assertEquals(3, table.row(6).home.basket?.points)
        assertEquals(6, table.row(6).home.basket?.jerseyNumber)
        assertTrue(table.blocks.flatten().all { it.away.basket == null })
    }

    @Test
    fun `trica s 10 na 13 oznacava samo 13`() {
        val table = buildRunningScoreTable(
            baskets(away(3), away(3), away(2), away(2), away(3, jersey = 23)), emptyList()
        )

        assertNull(table.row(11).away.basket)
        assertNull(table.row(12).away.basket)
        assertEquals(3, table.row(13).away.basket?.points)
        assertEquals(23, table.row(13).away.basket?.jerseyNumber)
    }

    @Test
    fun `kraj cetvrtine oznacava zadnji zbroj svake ekipe`() {
        val shots = baskets(home(2), away(3), home(3), home(1, quarter = 2), away(2, quarter = 2))
        val table = buildRunningScoreTable(
            shots, listOf(QuarterScoreUi(1, 5, 3, isFinished = true), QuarterScoreUi(2, 1, 2))
        )

        assertEquals(listOf(5), table.ends(TeamSide.Home))
        assertEquals(listOf(3), table.ends(TeamSide.Away))
    }

    @Test
    fun `nezavrsena cetvrtina nema oznake`() {
        val table = buildRunningScoreTable(baskets(home(2), away(2)), listOf(QuarterScoreUi(1, 2, 2)))

        assertTrue(table.ends(TeamSide.Home).isEmpty())
        assertTrue(table.ends(TeamSide.Away).isEmpty())
    }

    @Test
    fun `cetvrtina bez kosa zadrzava oznaku na prethodnom zbroju`() {
        val table = buildRunningScoreTable(
            baskets(home(2), away(3), home(2, quarter = 2)), finished(1, 2)
        )

        assertEquals(listOf(2, 4), table.ends(TeamSide.Home))
        assertEquals(listOf(3), table.ends(TeamSide.Away))
    }

    @Test
    fun `ekipa bez bodova nema oznaku kraja cetvrtine`() {
        val table = buildRunningScoreTable(baskets(home(2)), finished(1))

        assertEquals(listOf(2), table.ends(TeamSide.Home))
        assertTrue(table.ends(TeamSide.Away).isEmpty())
    }

    @Test
    fun `prazan tijek daje praznu tablicu`() {
        val table = buildRunningScoreTable(emptyList(), emptyList())

        assertEquals(List(4) { ROWS_PER_BLOCK }, table.blocks.map { it.size })
        assertEquals((1..160).toList(), table.blocks.flatten().map { it.total })
        assertTrue(table.blocks.flatten().all { it.home == ScoreCell() && it.away == ScoreCell() })
        assertEquals(0, table.homeTotal)
        assertEquals(0, table.awayTotal)
        assertNull(table.lastTotal)
    }

    @Test
    fun `ukupni rezultat jednak je zadnjem zbroju i zbroju cetvrtina`() {
        // namjerno izmiješan redoslijed: vrijedi sequence, a ne položaj u listi
        val shots = baskets(home(2), away(3), home(3), home(1, quarter = 2), away(2, quarter = 2)).shuffled()
        val table = buildRunningScoreTable(shots, listOf(QuarterScoreUi(2, 1, 2), QuarterScoreUi(1, 5, 3, true)))

        assertEquals(6, table.homeTotal)
        assertEquals(5, table.awayTotal)
        assertEquals(5, table.lastTotal)
        assertEquals(table.homeTotal, table.quarters.sumOf { it.home })
        assertEquals(table.awayTotal, table.quarters.sumOf { it.away })
        assertEquals(table.homeTotal, table.blocks.flatten().last { it.home.basket != null }.total)
        assertEquals(table.awayTotal, table.blocks.flatten().last { it.away.basket != null }.total)
        assertEquals(listOf(1, 2), table.quarters.map { it.quarter })
    }

    @Test
    fun `produzetak i rezultat iznad 160 dodaju novi blok`() {
        val shots = baskets(*Array(53) { home(3) }, home(2, quarter = 5))
        val table = buildRunningScoreTable(shots, finished(4, 5))

        assertEquals(5, table.blocks.size)
        assertEquals(161, table.homeTotal)
        assertEquals(listOf(159, 161), table.ends(TeamSide.Home))
    }

    @Test
    fun `odgovor bez is_finished i s praznim igracem se ispravno cita`() {
        val state = Gson().fromJson(
            stateJson(
                """,
                "score_by_quarter": [{"quarter":1,"home":0,"away":2}],
                "running_score": [{"event_id":"a","sequence":1,"team":"away","player_id":null,
                    "jersey_number":null,"points":2,"home_score":0,"away_score":2,"quarter":1}]"""
            ),
            MatchStateResponse::class.java
        ).data.toUi()

        assertFalse(state.quarterScores.single().isFinished)
        assertEquals(BasketUi(1, TeamSide.Away, null, 2, 0, 2, 1), state.baskets.single())
    }

    @Test
    fun `is_finished se cita iz odgovora`() {
        val state = Gson().fromJson(
            stateJson(""", "score_by_quarter": [{"quarter":1,"home":0,"away":2,"is_finished":true}]"""),
            MatchStateResponse::class.java
        ).data.toUi()

        assertTrue(state.quarterScores.single().isFinished)
    }

    @Test
    fun `odgovor bez tijeka rezultata daje prazne liste`() {
        val state = Gson().fromJson(stateJson(""), MatchStateResponse::class.java).data.toUi()

        assertTrue(state.baskets.isEmpty())
        assertTrue(state.quarterScores.isEmpty())
    }

    private fun stateJson(extra: String): String {
        val team = """{"club_team":{"id":1,"name":"KK"},"score":0,"team_fouls_current_quarter":0,
            "in_bonus":false,"timeouts":[],"hcc":[],"players":[],"coaches":[]}"""
        return """{"data":{"match_id":1,"status":"in_progress","current_quarter":1,"is_overtime":false,
            "home":$team,"away":$team$extra}}"""
    }
}
