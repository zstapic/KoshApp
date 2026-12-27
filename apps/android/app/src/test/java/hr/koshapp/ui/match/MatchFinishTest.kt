package hr.koshapp.ui.match

import com.google.gson.Gson
import hr.koshapp.data.model.MatchStateResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class MatchFinishTest {

    @Test
    fun `status finished i submitted znace da je utakmica zavrsena`() {
        assertTrue(state("finished").isFinished)
        assertTrue(state("submitted").isFinished)
    }

    @Test
    fun `utakmica u tijeku nije zavrsena`() {
        assertFalse(state("in_progress", quarterOpen = true).isFinished)
        assertFalse(state("in_progress", canFinish = true).isFinished)
    }

    @Test
    fun `zavrsena utakmica nema otvorenu cetvrtinu i ne moze se ponovno zavrsiti`() {
        val state = state("finished")

        assertFalse(state.canFinish)
        assertFalse(state.quarterOpen)
        assertEquals(68, state.homeTeam.score)
        assertEquals(61, state.awayTeam.score)
    }

    private fun state(status: String, quarterOpen: Boolean = false, canFinish: Boolean = false): MatchUiState {
        fun team(score: Int) = """{"club_team":{"id":1,"name":"KK"},"score":$score,"team_fouls_current_quarter":0,
            "in_bonus":false,"timeouts":[],"hcc":[],"players":[],"coaches":[]}"""
        return Gson().fromJson(
            """{"data":{"match_id":1,"status":"$status","current_quarter":4,"is_overtime":false,
                "quarter_open":$quarterOpen,"can_finish":$canFinish,"home":${team(68)},"away":${team(61)}}}""",
            MatchStateResponse::class.java
        ).data.toUi()
    }
}
