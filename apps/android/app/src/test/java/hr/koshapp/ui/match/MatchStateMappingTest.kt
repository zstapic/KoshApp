package hr.koshapp.ui.match

import com.google.gson.Gson
import hr.koshapp.data.model.MatchStateResponse
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

// KOSH-131: MatchUiState nosi sve podatke koje API vraća, a stari odgovor (bez novih polja) i dalje radi
class MatchStateMappingTest {

    private val player = """{"player_id":1,"jersey_number":4,"first_name":"Luka","last_name":"Babic","license_number":"001",
        "is_captain":true,"is_starter":true,"entered_game":false,"points":6,
        "fouls":[{"event_id":"e1","type":"P","quarter":1},{"event_id":"e2","type":"T","quarter":3}],
        "foul_count":2,"on_court":true,"is_disqualified":false}"""

    private val coach = """{"coach_id":7,"first_name":"Ivan","last_name":"Kovacic","license_number":"788","role":"head",
        "fouls":[{"event_id":"e3","type":"C","quarter":2}],"is_disqualified":false}"""

    @Test
    fun `nova polja igraca i trenera dolaze u UI stanje`() {
        val team = toUi(
            """{"club_team":{"id":1,"name":"KK A"},"score":10,"team_fouls_current_quarter":1,
            "team_fouls_by_quarter":[2,4,1,3],"in_bonus":false,"timeouts":[],"hcc":[],
            "players":[$player],"coaches":[$coach]}"""
        ).homeTeam

        val p = team.players.single()
        assertEquals("001", p.licenseNumber)
        assertTrue(p.isCaptain)
        assertTrue(p.isStarter)
        assertFalse(p.enteredGame)
        assertEquals(listOf(FoulUi("P", 1), FoulUi("T", 3)), p.foulList)
        assertEquals(2, p.fouls)

        val c = team.coaches.single()
        assertEquals("788", c.licenseNumber)
        assertEquals(listOf(FoulUi("C", 2)), c.foulList)

        assertEquals(listOf(2, 4, 1, 3), team.teamFoulsByQuarter)
        assertEquals(1, team.teamFoulsInQuarter)
    }

    @Test
    fun `stari odgovor bez novih polja daje prazne vrijednosti`() {
        val team = toUi(
            """{"club_team":{"id":1,"name":"KK A"},"score":0,"team_fouls_current_quarter":0,
            "in_bonus":false,"timeouts":[],"hcc":[],"players":[{"player_id":1,"jersey_number":4,"points":0,
            "foul_count":0,"on_court":true,"is_disqualified":false}],"coaches":[{"coach_id":7,"role":"head"}]}"""
        ).homeTeam

        assertEquals(listOf(0, 0, 0, 0), team.teamFoulsByQuarter)
        val p = team.players.single()
        assertNull(p.licenseNumber)
        assertFalse(p.isStarter)
        assertFalse(p.enteredGame)
        assertTrue(p.foulList.isEmpty())
        assertTrue(team.coaches.single().foulList.isEmpty())
    }

    @Test
    fun `timeouti nose minutu po poluvremenu`() {
        val team = toUi(
            """{"club_team":{"id":1,"name":"KK A"},"score":0,"team_fouls_current_quarter":0,"in_bonus":false,
            "timeouts":[{"event_id":"a","number":1,"quarter":1,"minute":7},
                        {"event_id":"b","number":2,"quarter":2,"minute":3},
                        {"event_id":"c","number":3,"quarter":3,"minute":null},
                        {"event_id":"d","number":4,"quarter":5,"minute":2}],
            "hcc":[{"event_id":"h","quarter":1,"minute":8}],"players":[],"coaches":[]}"""
        ).homeTeam

        assertEquals(listOf<Int?>(7, 3), team.timeoutMinutesFirstHalf)
        assertEquals(listOf<Int?>(null), team.timeoutMinutesSecondHalf)
        assertEquals(listOf<Int?>(2), team.timeoutMinutesOvertime)
        assertEquals(listOf("Q1 8"), team.hccUsed)
    }

    @Test
    fun `prikazi se prebacuju redom i vracaju na prvi`() {
        assertEquals(MatchViewMode.Classic, MatchViewMode.Modern.next())
        assertEquals(MatchViewMode.Modern, MatchViewMode.Classic.next())
    }

    private fun toUi(homeTeamJson: String): MatchUiState {
        val away = """{"club_team":{"id":2,"name":"KK B"},"score":0,"team_fouls_current_quarter":0,
            "in_bonus":false,"timeouts":[],"hcc":[],"players":[],"coaches":[]}"""
        return Gson().fromJson(
            """{"data":{"match_id":1,"status":"in_progress","current_quarter":1,"is_overtime":false,
                "quarter_open":true,"can_finish":false,"home":$homeTeamJson,"away":$away}}""",
            MatchStateResponse::class.java
        ).data.toUi()
    }
}