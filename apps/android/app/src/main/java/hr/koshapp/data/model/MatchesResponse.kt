package hr.koshapp.data.model

import com.google.gson.annotations.SerializedName

data class Utakmica(
    val id: Int,
    @SerializedName("broj_utakmice") val brojUtakmice: Int?,
    val kolo: Int?,
    @SerializedName("selekcija_domacin") val selekcijaDomacin: Selekcija?,
    @SerializedName("selekcija_gost") val selekcijaGost: Selekcija?,
    @SerializedName("datum_vrijeme") val datumVrijeme: String?,
    val dvorana: Dvorana?,
    @SerializedName("rezultat_domacin") val rezultatDomacin: Int?,
    @SerializedName("rezultat_gost") val rezultatGost: Int?,
    val status: String?,
    val pocetak: String?,
    val zavrsetak: String?,
)

data class Dvorana(
    val id: Int?,
    val naziv: String?,
    val mjesto: String?
)

data class Selekcija(
    val id: Int?,
    val naziv: String?,
    val klub: Klub?
)

data class Klub(
    val id: Int?,
    val naziv: String?
)