package hr.koshapp.ui.match

import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import hr.koshapp.data.model.MatchEventRequest
import hr.koshapp.data.remote.RetrofitClient
import hr.koshapp.data.repository.EventRejectedException
import hr.koshapp.data.repository.MatchStateRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.util.UUID

sealed interface MatchScreenState {
    data object Loading : MatchScreenState
    data object Error : MatchScreenState
    data class Success(val match: MatchUiState) : MatchScreenState
}

class MatchViewModel(
    private val matchId: Int,
    private val repository: MatchStateRepository
) : ViewModel() {

    private val _uiState = MutableStateFlow<MatchScreenState>(MatchScreenState.Loading)
    val uiState: StateFlow<MatchScreenState> = _uiState.asStateFlow()

    private val _selected = MutableStateFlow<SelectedPlayer?>(null)
    val selected: StateFlow<SelectedPlayer?> = _selected.asStateFlow()

    private val _benchSelection = MutableStateFlow<BenchSelection?>(null)
    val benchSelection: StateFlow<BenchSelection?> = _benchSelection.asStateFlow()

    // ekipa za koju je otvoren popup izbora minute timeouta (null ako popup nije otvoren)
    private val _timeoutTeam = MutableStateFlow<TeamSide?>(null)
    val timeoutTeam: StateFlow<TeamSide?> = _timeoutTeam.asStateFlow()

    // ekipa za koju je otvoren popup izbora minute HCC-a (null ako popup nije otvoren)
    private val _hccTeam = MutableStateFlow<TeamSide?>(null)
    val hccTeam: StateFlow<TeamSide?> = _hccTeam.asStateFlow()

    // zamjena u tijeku (null ako popup nije otvoren)
    private val _substitution = MutableStateFlow<SubstitutionDraft?>(null)
    val substitution: StateFlow<SubstitutionDraft?> = _substitution.asStateFlow()

    // popup "Jeste li sigurni da želite završiti utakmicu?"
    private val _confirmFinish = MutableStateFlow(false)
    val confirmFinish: StateFlow<Boolean> = _confirmFinish.asStateFlow()

    // popup "Jeste li sigurni da želite završiti četvrtinu?"
    private val _confirmEndQuarter = MutableStateFlow(false)
    val confirmEndQuarter: StateFlow<Boolean> = _confirmEndQuarter.asStateFlow()

    // popup "Poništiti zadnji događaj?"
    private val _confirmUndo = MutableStateFlow(false)
    val confirmUndo: StateFlow<Boolean> = _confirmUndo.asStateFlow()

    private val _sending = MutableStateFlow(false)
    val sending: StateFlow<Boolean> = _sending.asStateFlow()

    private val _error = MutableStateFlow<EventError?>(null)
    val error: StateFlow<EventError?> = _error.asStateFlow()

    // Događaj koji je poslan, a nismo dobili odgovor (npr. nestalo je mreže).
    // Kod ponovnog pokušaja šaljemo isti id, pa poslužitelj ne napravi duplikat.
    private var pending: PendingEvent? = null

    init {
        load()
    }

    fun load() {
        _uiState.value = MatchScreenState.Loading
        _selected.value = null
        _benchSelection.value = null
        _timeoutTeam.value = null
        _hccTeam.value = null
        _substitution.value = null
        _confirmFinish.value = false
        _confirmEndQuarter.value = false
        _confirmUndo.value = false
        viewModelScope.launch {
            repository.getMatchState(matchId)
                .onSuccess { _uiState.value = MatchScreenState.Success(it.toUi()) }
                .onFailure { _uiState.value = MatchScreenState.Error }
        }
    }

    // Dodir na igrača otvara popup za tog igrača.
    fun onPlayerClick(side: TeamSide, playerId: Int) {
        if (!isQuarterOpen()) return
        _error.value = null
        _selected.value = SelectedPlayer(side, playerId)
    }

    //Dodir na (pomocnog) trenera ili igrača klupe otvara odgovarajući popup

    fun onBenchPlayerClick(side: TeamSide, playerId: Int) {
        if (!isQuarterOpen()) return
        _error.value = null
        _benchSelection.value = BenchSelection.Player(side, playerId)
    }

    fun onCoachClick(side: TeamSide, coachId: Int) {
        if (!isQuarterOpen()) return
        _error.value = null
        _benchSelection.value = BenchSelection.Coach(side, coachId)
    }

    fun clearBenchSelection() {
        _error.value = null
        _benchSelection.value = null
    }

    // Zatvaranje popupa.
    fun clearSelection() {
        _error.value = null
        _selected.value = null
    }

    // Dodir na slobodno polje timeouta otvara popup za izbor minute.
    fun onTimeoutClick(side: TeamSide) {
        if (!isQuarterOpen()) return
        _error.value = null
        _timeoutTeam.value = side
    }

    fun clearTimeoutPicker() {
        _error.value = null
        _timeoutTeam.value = null
    }

    // Dodir na slobodno HCC polje otvara popup za izbor minute.
    fun onHccClick(side: TeamSide) {
        if (!isQuarterOpen()) return
        _error.value = null
        _hccTeam.value = side
    }

    fun clearHccPicker() {
        _error.value = null
        _hccTeam.value = null
    }

    // Dodir na "Zamjena" otvara popup za zamjenu u toj ekipi.
    fun onSubstitutionClick(side: TeamSide) {
        if (!isQuarterOpen()) return
        _error.value = null
        _substitution.value = SubstitutionDraft(side)
    }

    // Ponovni dodir na već odabranog igrača poništava odabir.
    fun onSubstitutionOut(playerId: Int) {
        _error.value = null
        _substitution.update { it?.copy(outId = if (it.outId == playerId) null else playerId) }
    }

    fun onSubstitutionIn(playerId: Int) {
        _error.value = null
        _substitution.update { it?.copy(inId = if (it.inId == playerId) null else playerId) }
    }

    fun clearSubstitution() {
        _error.value = null
        _substitution.value = null
    }

    // Zamjena: igrač koji ulazi je obavezan, a igrač koji izlazi je opcionalan
    // samo kada je ekipa na terenu ostala s manje od 5 igrača (provjerava poslužitelj).
    fun onSubstitutionConfirm() {
        val draft = _substitution.value ?: return
        val playerIn = draft.inId ?: return
        send("substitution", draft.side, playerId = playerIn, playerOutId = draft.outId)
    }

    // Koš za odabranog igrača.
    fun onScore(points: Int) {
        val player = _selected.value ?: return
        send("score_$points", player.side, playerId = player.playerId)
    }

    // Faul za odabranog igrača (foul_personal, foul_technical, ...).
    fun onFoul(type: String) {
        val player = _selected.value ?: return
        send(type, player.side, playerId = player.playerId)
    }

    // Faul za odabranog (pomoćnog) trenera ili igrača klupe.
    // Sve se upisuje glavnom treneru. Glavnom ide odabrani tip (C, B ili D), a pomoćnom treneru
    // i igraču s klupe uvijek tehnička pogreška klupe glavnom treneru (B). Kod diskvalifikacije
    // šalje se i tko je isključen, da poslužitelj zna da više ne smije dobiti faul.
    fun onBenchFoul(type: String) {
        val selection = _benchSelection.value ?: return
        val match = (_uiState.value as? MatchScreenState.Success)?.match ?: return
        val team = if (selection.side == TeamSide.Home) match.homeTeam else match.awayTeam
        val headCoach = team.coaches.firstOrNull { it.role == "HC" } ?: return
        val isHeadCoach = selection is BenchSelection.Coach && selection.coachId == headCoach.id

        if (isHeadCoach) {
            send(type = type, side = selection.side, coachId = headCoach.id)
            return
        }

        val disqualified = type == BenchFoulType.DISQUALIFYING
        send(
            type = BenchFoulType.BENCH_TECHNICAL,
            side = selection.side,
            playerId = if (disqualified && selection is BenchSelection.Player) selection.playerId else null,
            coachId = headCoach.id,
            assistantCoachId = if (disqualified && selection is BenchSelection.Coach) selection.coachId else null
        )
    }

    // Dodir na "Završi četvrtinu" otvara potvrdu, da se ne stisne slučajno.
    fun onEndQuarterClick() {
        if (!isQuarterOpen()) return
        _error.value = null
        _confirmEndQuarter.value = true
    }

    fun clearEndQuarterConfirm() {
        _error.value = null
        _confirmEndQuarter.value = false
    }

    // Potvrda (DA): događaj kraja četvrtine nema ekipu ni igrača.
    fun onEndQuarterConfirm() {
        send("quarter_end", null)
    }

    // Dodir na "Završi utakmicu" otvara potvrdu s konačnim rezultatom.
    fun onFinishClick() {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        if (!current.match.canFinish) return
        _error.value = null
        _confirmFinish.value = true
    }

    fun clearFinishConfirm() {
        _error.value = null
        _confirmFinish.value = false
    }

    // Potvrda (DA): nakon greške popup ostaje otvoren, a ponovljeni zahtjev je siguran.
    fun onFinishConfirm() {
        if (_sending.value) return

        _error.value = null
        _sending.value = true
        viewModelScope.launch {
            repository.finishMatch(matchId)
                .onSuccess {
                    _confirmFinish.value = false
                    _uiState.value = MatchScreenState.Success(it.toUi())
                }
                .onFailure { e ->
                    _error.value = EventError((e as? EventRejectedException)?.serverMessage)
                }
            _sending.value = false
        }
    }

    // Početak sljedeće četvrtine. Poslužitelj je otvara prvim događajem u njoj,
    // pa se ovdje samo prebacuje prikaz na četvrtinu N+1 (ekipni faulovi su već 0).
    fun onStartNextQuarter() {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        val match = current.match
        if (match.quarterOpen || match.canFinish || match.isFinished) return
        val next = match.quarter + 1
        _error.value = null
        _uiState.value = MatchScreenState.Success(
            match.copy(quarter = next, isOvertime = next > 4, quarterOpen = true)
        )
    }

    // Dodir na gumb "Poništi" otvara potvrdu. Poništava se samo zadnji događaj.
    fun onUndoClick() {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        if (current.match.lastEvent == null || current.match.isFinished || _sending.value) return
        _error.value = null
        _confirmUndo.value = true
    }

    fun clearUndoConfirm() {
        _error.value = null
        _confirmUndo.value = false
    }

    // Potvrda (DA): poslužitelj poništava točno taj događaj (id), pa ponovljeni zahtjev
    // ne može poništiti i sljedeći događaj.
    fun onUndoConfirm() {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        val event = current.match.lastEvent ?: return
        if (_sending.value) return

        _sending.value = true
        viewModelScope.launch {
            repository.undoEvent(matchId, event.id)
                .onSuccess {
                    _confirmUndo.value = false
                    _uiState.value = MatchScreenState.Success(it.toUi())
                }
                .onFailure { e ->
                    _error.value = EventError(if (e is EventRejectedException) e.serverMessage else null)
                }
            _sending.value = false
        }
    }

    // Dok je četvrtina završena, ne otvaraju se popupi za nove događaje.
    private fun isQuarterOpen(): Boolean =
        (_uiState.value as? MatchScreenState.Success)?.match?.let { it.quarterOpen && !it.isFinished } == true

    // Timeout odabrane ekipe u odabranoj minuti.
    fun onTimeout(minute: Int) {
        val side = _timeoutTeam.value ?: return
        send("timeout", side, minute = minute)
    }


    // HCC glavnog trenera odabrane ekipe u odabranoj minuti (četvrtinu dodaje send).
    fun onHcc(minute: Int) {
        val side = _hccTeam.value ?: return
        val match = (_uiState.value as? MatchScreenState.Success)?.match ?: return
        val team = if (side == TeamSide.Home) match.homeTeam else match.awayTeam
        val headCoach = team.coaches.firstOrNull { it.role == "HC" }
        if (headCoach == null) {
            _error.value = EventError("Ekipa nema upisanog glavnog trenera.")
            return
        }
        send("HCC", side, coachId = headCoach.id, minute = minute)
    }

    // Zajednički put za sve vrste događaja: nova vrsta je samo drugačiji type i polja.
    private fun send(
        type: String,
        side: TeamSide?,
        playerId: Int? = null,
        playerOutId: Int? = null,
        minute: Int? = null,
        coachId: Int? = null,
        assistantCoachId: Int? = null,
    ) {
        val current = _uiState.value as? MatchScreenState.Success ?: return
        if (_sending.value) return

        val body = EventBody(
            type = type,
            team = when (side) {
                TeamSide.Home -> "home"
                TeamSide.Away -> "away"
                null -> null   // kraj četvrtine nema ekipu
            },
            playerId = playerId,
            playerOutId = playerOutId,
            coachId = coachId,
            assistantCoachId = assistantCoachId,
            minute = minute,
            quarter = current.match.quarter
        )

        // ponovni pokušaj istog događaja koristi isti id, pa nema duplikata
        val event = pending?.takeIf { it.body == body }
            ?: PendingEvent(UUID.randomUUID().toString(), body)
        pending = event

        _sending.value = true
        viewModelScope.launch {
            repository.addEvent(
                matchId,
                MatchEventRequest(
                    id = event.id,
                    type = body.type,
                    team = body.team,
                    playerId = body.playerId,
                    playerOutId = body.playerOutId,
                    coachId = body.coachId,
                    assistantCoachId = body.assistantCoachId,
                    quarter = body.quarter,
                    minute = body.minute
                )
            )
                .onSuccess {
                    pending = null
                    _selected.value = null
                    _benchSelection.value = null
                    _timeoutTeam.value = null
                    _hccTeam.value = null
                    _substitution.value = null
                    _confirmEndQuarter.value = false
                    _uiState.value = MatchScreenState.Success(it.toUi())
                }
                .onFailure { e ->
                    if (e is EventRejectedException) {
                        // poslužitelj je odgovorio, pa ovaj događaj više ne ponavljamo
                        pending = null
                        _error.value = EventError(e.serverMessage)
                    } else {
                        _error.value = EventError(null)
                    }
                }
            _sending.value = false
        }
    }

    fun clearError() {
        _error.value = null
    }

    private data class EventBody(
        val type: String,
        val team: String?,
        val playerId: Int?,
        val playerOutId: Int?,
        val coachId: Int?,
        val assistantCoachId: Int?,
        val minute: Int?,
        val quarter: Int
    )

    private data class PendingEvent(val id: String, val body: EventBody)

    companion object {
        fun factory(matchId: Int): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                MatchViewModel(matchId, MatchStateRepository(RetrofitClient.matchStateApi))
            }
        }
    }
}