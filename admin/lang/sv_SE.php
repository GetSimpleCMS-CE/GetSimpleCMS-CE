<?php

/**
 * Swedish Language File
 *
 * Date:		2025.05.05
 * Revision:	2026.12.15
 * Version:		GetSimple 3.3.24 CE
 * Translators:	Thomasgrumpy, GS Team
 *
 * @package GetSimple
 * @subpackage Language
 */

$i18n = [

	/* 
	 * For: install.php
	 */
"PHPVER_ERROR"	=>	"<b>Kan inte fortsätta:</b> PHP 7.4 eller högre krävs, du har ",
"SIMPLEXML_ERROR"	=>	"<b>Kan inte fortsätta:</b> <em>SimpleXML</em> är inte installerat",
"CURL_WARNING"	=>	"<b>Varning:</b> <em>cURL</em> är inte installerat",
"TZ_WARNING"	=>	"<b>Varning:</b> <em>date_default_timezone_set</em> saknas",
"WEBSITENAME_ERROR"	=>	"<b>Fel:</b> Ett problem uppstod med webbplatsens titel",
"WEBSITEURL_ERROR"	=>	"<b>Fel:</b> Ett problem uppstod med webbplatsens URL",
"USERNAME_ERROR"	=>	"<b>Fel:</b> Användarnamn angavs inte",
"EMAIL_ERROR"	=>	"<b>Fel:</b> Ett problem uppstod med din e-postadress",
"CHMOD_ERROR"	=>	"<b>Kan inte fortsätta:</b> Kan inte skriva till konfigurationsfilen. CHMOD 755 eller 777 på mapparna <code>/data</code>, <code>/backups</code> och undermappar, och försök igen.",
"EMAIL_COMPLETE"	=>	"Installationen slutförd",
"EMAIL_USERNAME"	=>	"Ditt användarnamn är",
"EMAIL_PASSWORD"	=>	"Ditt nya lösenord är",
"EMAIL_LOGIN"	=>	"Logga in här",
"EMAIL_THANKYOU"	=>	"Tack för att du använder",
"NOTE_REGISTRATION"	=>	"Din registreringsinformation har skickats till",
"NOTE_REGERROR"	=>	"<b>Fel:</b> Ett problem uppstod vid utskick av registreringsinformationen via e-post. Vänligen notera lösenordet nedan",
"NOTE_USERNAME"	=>	"Ditt användarnamn är",
"NOTE_PASSWORD"	=>	"och ditt lösenord är",
"INSTALLATION"	=>	"Installation",
"LABEL_WEBSITE"	=>	"Webbplatsnamn",
"LABEL_BASEURL"	=>	"Webbplats-URL",
"LABEL_SUGGESTION"	=>	"Vårt förslag är",
"LABEL_USERNAME"	=>	"Användarnamn",
"LABEL_DISPNAME"	=>	"Visningsnamn",
"LABEL_EMAIL"	=>	"E-postadress",
"LABEL_INSTALL"	=>	"Installera nu!",
"SELECT_LANGUAGE"	=>	"Välj språk",
"CONTINUE_SETUP"	=>	"Fortsätt med installationen",
"DOWNLOAD_LANG"	=>	"Ladda ner språk",
"SITE_UPDATED"	=>	"Din webbplats har uppdaterats",
"SERVICE_UNAVAILABLE"	=>	"Denna sida är tillfälligt otillgänglig",

	/* 
	 * For: pages.php
	 */
"MENUITEM_SUBTITLE"	=>	"menyalternativ",
"HOMEPAGE_SUBTITLE"	=>	"startsida",
"PRIVATE_SUBTITLE"	=>	"privat",
"EDITPAGE_TITLE"	=>	"Redigera sida",
"VIEWPAGE_TITLE"	=>	"Visa sida",
"DELETEPAGE_TITLE"	=>	"Radera sida",
"PAGE_MANAGEMENT"	=>	"Sidhantering",
"TOGGLE_STATUS"	=>	"Ändra status",
"TOTAL_PAGES"	=>	"totalt antal sidor",
"ALL_PAGES"	=>	"Sidor",

	/* 
	 * For: edit.php
	 */
"PAGE_NOTEXIST"	=>	"Den begärda sidan existerar inte",
"BTN_SAVEPAGE"	=>	"Spara sida",
"BTN_SAVEUPDATES"	=>	"Spara uppdateringar",
"DEFAULT_TEMPLATE"	=>	"Standardmall",
"NONE"	=>	"Ingen",
"PAGE"	=>	"Sida",
"NEW_PAGE"	=>	"Ny sida",
"PAGE_EDIT_MODE"	=>	"Redigera sida",
"CREATE_NEW_PAGE"	=>	"Lägg till ny sida",
"VIEW"	=>	"Visa",
"PAGE_OPTIONS"	=>	"Sidinställningar",
"SLUG_URL"	=>	"Egen URL (Slug)",
"TAG_KEYWORDS"	=>	"Taggar och nyckelord",
"PARENT_PAGE"	=>	"Överordnad sida",
"TEMPLATE"	=>	"Sidmall",
"KEEP_PRIVATE"	=>	"Sidans synlighet",
"ADD_TO_MENU"	=>	"Lägg till denna sida i menyn",
"PRIORITY"	=>	"Prioritet",
"MENU_TEXT"	=>	"Menytext",
"LABEL_PAGEBODY"	=>	"Sidinnehåll",
"CANCEL"	=>	"Avbryt",
"BACKUP_AVAILABLE"	=>	"Säkerhetskopia tillgänglig",
"MAX_FILE_SIZE"	=>	"Maximal filstorlek",
"LAST_SAVED"	=>	"Sidan senast sparad av %s den",
"FILE_UPLOAD"	=>	"Filuppladdning",
"OR"	=>	"eller",
"SAVE_AND_CLOSE"	=>	"Spara och stäng",
"PAGE_UNSAVED"	=>	"Sidan har osparade ändringar",

	/* 
	 * For: upload.php
	 */
"ERROR_UPLOAD"	=>	"Ett problem uppstod vid filuppladdningen",
"FILE_SUCCESS_MSG"	=>	"Lyckades! Filens placering",
"FILE_MANAGEMENT"	=>	"Filhantering",
"UPLOADED_FILES"	=>	"Uppladdade filer",
"SHOW_ALL"	=>	"Visa alla",
"VIEW_FILE"	=>	"Visa fil",
"DELETE_FILE"	=>	"Radera fil",
"TOTAL_FILES"	=>	"totalt antal filer och mappar",

	/* 
	 * For: logout.php
	 */
"MSG_LOGGEDOUT"	=>	"Du är nu utloggad.",

	/* 
	 * For: index.php
	 */
"LOGIN"	=>	"Logga in",
"USERNAME"	=>	"Användarnamn",
"PASSWORD"	=>	"Lösenord",
"FORGOT_PWD"	=>	"Glömt lösenord?",
"CONTROL_PANEL"	=>	"Kontrollpanelinloggning",

	/* 
	 * For: navigation.php
	 */
"CURRENT_MENU"	=>	"Aktuell meny",
"NO_MENU_PAGES"	=>	"Det finns inga sidor som är inställda att visas i huvudmenyn",

	/* 
	 * For: theme-edit.php
	 */
"TEMPLATE_FILE"	=>	"Mallfilen <b>%s</b> har uppdaterats!",
"THEME_MANAGEMENT"	=>	"Temahantering",
"EDIT_THEME"	=>	"Temaredigering",
"EDITING_FILE"	=>	"Redigerar fil",
"BTN_SAVECHANGES"	=>	"Spara ändringar",
"EDIT"	=>	"Redigera",

	/* 
	 * For: support.php
	 */
"SETTINGS_UPDATED"	=>	"Dina inställningar har uppdaterats",
"UNDO"	=>	"Ångra",
"SUPPORT"	=>	"Support",
"SETTINGS"	=>	"Inställningar",
"ERROR"	=>	"Fel",
"BTN_SAVESETTINGS"	=>	"Spara inställningar",
"VIEW_FAILED_LOGIN"	=>	"Visa misslyckade inloggningsförsök",

	/* 
	 * For: log.php
	 */
"MSG_HAS_BEEN_CLR"	=>	" har rensats",
"LOGS"	=>	"Loggar",
"VIEWING"	=>	"Visar",
"LOG_FILE"	=>	"Loggfil",
"CLEAR_ALL_DATA"	=>	"Rensa all data från",
"CLEAR_THIS_LOG"	=>	"Rensa denna logg",
"LOG_FILE_ENTRY"	=>	"LOGGFILPOST",
"THIS_COMPUTER"	=>	"Denna dator",

	/* 
	 * For: backup-edit.php
	 */
"BAK_MANAGEMENT"	=>	"Hantering av säkerhetskopior",
"ASK_CANCEL"	=>	"Avbryt", // 'c' är snabbtangenten
"ASK_RESTORE"	=>	"Återställ", // 'r' är snabbtangenten
"ASK_DELETE"	=>	"Radera", // 'd' är snabbtangenten
"BACKUP_OF"	=>	"Säkerhetskopia av",
"PAGE_TITLE"	=>	"Sidtitel",
"YES"	=>	"Ja",
"NO"	=>	"Nej",
"DATE"	=>	"Datum",
"PERMS"	=>	"Behörigheter",

	/* 
	 * For: components.php
	 */
"COMPONENTS"	=>	"Komponenter",
"DELETE_COMPONENT"	=>	"Radera komponent",
"EDIT"	=>	"Redigera",
"ADD_COMPONENT"	=>	"Lägg till komponent", // 'a' är snabbtangenten
"SAVE_COMPONENTS"	=>	"Spara komponenter",

	/* 
	 * For: sitemap.php
	 */
"SITEMAP_CREATED"	=>	"Webbplatskarta skapad! Vi har också pingat 4 sökmotorer om uppdateringen",
"SITEMAP_ERRORPING"	=>	"Webbplatskarta skapad, men ett fel uppstod vid pingning av en eller flera sökmotorer",
"SITEMAP_ERROR"	=>	"Din webbplatskarta kunde inte genereras",
"SITEMAP_WAIT"	=>	"<b>Vänligen vänta:</b> Skapar webbplatsens karta",

	/* 
	 * For: theme.php
	 */
"THEME_CHANGED"	=>	"Ditt tema har ändrats",
"CHOOSE_THEME"	=>	"Välj ditt tema",
"ACTIVATE_THEME"	=>	"Aktivera tema",
"THEME_SCREENSHOT"	=>	"Skärmbild av tema",
"THEME_PATH"	=>	"Temamappens sökväg",

	/* 
	 * For: resetpassword.php
	 */
"RESET_PASSWORD"	=>	"Återställ lösenord",
"YOUR_NEW"	=>	"Ditt nya",
"PASSWORD_IS"	=>	"lösenord är",
"ATTEMPT"	=>	"Försök",
"MSG_PLEASE_EMAIL"	=>	"Vänligen ange det användarnamn som är registrerat på detta system, och ett nytt lösenord kommer att skickas till e-postadressen.",
"SEND_NEW_PWD"	=>	"Skicka nytt lösenord",

	/* 
	 * For: settings.php
	 */
"GENERAL_SETTINGS"	=>	"Allmänna inställningar",
"WEBSITE_SETTINGS"	=>	"Webbplatsinställningar",
"LOCAL_TIMEZONE"	=>	"Lokal tidszon",
"LANGUAGE"	=>	"Språk",
"USE_FANCY_URLS"	=>	"Använd snygga URL:er - <b style=\"font-weight:100\">Kräver att din host har <code>mod_rewrite</code> aktiverat</b>",
"ENABLE_HTML_ED"	=>	"<b>Aktivera HTML-redigeraren</b>",
"WARN_EMAILINVALID"	=>	"VARNING: Denna e-postadress verkar inte vara giltig!",
"ONLY_NEW_PASSWORD"	=>	"Ange endast ett lösenord nedan om du vill ändra ditt nuvarande",
"NEW_PASSWORD"	=>	"Nytt lösenord",
"CONFIRM_PASSWORD"	=>	"Bekräfta lösenord",
"PASSWORD_NO_MATCH"	=>	"Lösenorden matchar inte",
"PERMALINK"	=>	"Egen permalänkstruktur",
"MORE"	=>	"mer",
"HELP"	=>	"hjälp",
"FLUSHCACHE"	=>	"Töm all cache",
"FLUSHCACHE-SUCCESS"	=>	"Cache tömd",
"DISPLAY_NAME"	=>	"Ett namn för offentlig visning som inte är ditt användarnamn",

	/* 
	 * For: health-check.php
	 */
"WEB_HEALTH_CHECK"	=>	"Webbplatsens hälsokontroll",
"VERSION"	=>	"Version",
"UPG_NEEDED"	=>	"Uppgradering rekommenderas",
"CANNOT_CHECK"	=>	"Kunde inte söka efter uppgradering!",
"LATEST_VERSION"	=>	"Senaste versionen är installerad",
"SERVER_SETUP"	=>	"Serverinställningar",
"OR_GREATER_REQ"	=>	"eller högre krävs",
"OK"	=>	"OK",
"INSTALLED"	=>	"Installerat",
"NOT_INSTALLED"	=>	"Inte installerat",
"WARNING"	=>	"Varning",
"DATA_FILE_CHECK"	=>	"Integritetskontroll av datafil",
"DIR_PERMISSIONS"	=>	"Mappbehörigheter",
"EXISTANCE"	=>	"%s existens",
"MISSING_FILE"	=>	"Fil saknas",
"BAD_FILE"	=>	"Ogiltig fil",
"NO_FILE"	=>	"Ingen fil",
"GOOD_D_FILE"	=>	"Giltig 'Neka'-fil",
"GOOD_A_FILE"	=>	"Giltig 'Tillåt'-fil",
"CANNOT_DEL_FILE"	=>	"Kan inte radera fil",
"DOWNLOAD"	=>	"Ladda ner",
"WRITABLE"	=>	"Skrivbar",
"NOT_WRITABLE"	=>	"Inte skrivbar",
	
	# new to 3.3.23 Enhanced Security
	"SECURITY"				=>	"Säkerhet",
	"HTACCESS_TEST_EXPLANATION"	=>	"Detta test verifierar att känsliga kataloger faktiskt är skyddade genom att försöka komma åt dem via HTTP. Detta säkerställer att .htaccess-filerna fungerar korrekt.",
	"CRITICAL_SECURITY_RISK"	=>	"KRITISK SÄKERHETSRISK",
	"CANNOT_VERIFY"			=>	"Kan inte verifieras",
	"CANNOT_TEST"			=>	"Kan inte testas",
	"APPLICATION_LEVEL_PROTECTION"	=>	"Skydd på applikationsnivå (index.php)",
	"DEFENSE_IN_DEPTH" 		=>	"Försvar på djupet",
	"INDEX_PHP_EXPLANATION"	=>	"Dessa skyddsfiler ger säkerhet på applikationsnivå som fungerar även om .htaccess är inaktiverat. Detta är ditt primära skydd mot obehörig åtkomst.",
	"INDEX_PHP_RECOMMENDATION"	=>	"Placera skyddsfilerna index.php i känsliga kataloger för försvar på djupet",
	"RECOMMENDATION"		=>	"Rekommendation",
	"CRITICAL"				=>	"KRITISK",
	"EFFECTIVENESS"			=>	"Effektivitet",
	"PLACE_INDEX"			=>	"Placera de medföljande index.php-filerna i",
	"FILES_PROVIDE"			=>	"Dessa filer ger försvar på djupet även om .htaccess misslyckas.",

	/* 
	 * For: footer.php
	 */
"POWERED_BY"	=>	"Drivs av",

	/* 
	 * For: backups.php
	 */
"PAGE_BACKUPS"	=>	"Säkerhetskopior av sida",
"ASK_DELETE_ALL"	=>	"Radera alla",
"DELETE_ALL_BAK"	=>	"Radera alla säkerhetskopior?",
"TOTAL_BACKUPS"	=>	"totalt antal säkerhetskopior",

	/* 
	 * For: archive.php
	 */
"SUCC_WEB_ARCHIVE"	=>	"Ett arkiv av din webbplats har skapats",
"SUCC_WEB_ARC_DEL"	=>	"Det valda arkivet har raderats",
"WEBSITE_ARCHIVES"	=>	"Webbplatsarkiv",
"ARCHIVE_DELETED"	=>	"Arkiv raderat",
"CREATE_NEW_ARC"	=>	"Skapa ett nytt arkiv",
"ASK_CREATE_ARC"	=>	"Skapa nytt arkiv nu",
"CREATE_ARC_WAIT"	=>	"<b>Vänligen vänta:</b> Skapar webbplatsarkiv...",
"DOWNLOAD_ARCHIVES"	=>	"Ladda ner arkiv",
"DELETE_ARCHIVE"	=>	"Radera arkiv",
"TOTAL_ARCHIVES"	=>	"totalt antal arkiv",

	/* 
	 * For: include-nav.php
	 */
"WELCOME"	=>	"Välkommen", // används som 'Välkommen ANVÄNDARNAMN!'
"TAB_PAGES"	=>	"Sidor",
"TAB_FILES"	=>	"Filer",
"TAB_THEME"	=>	"Tema",
"TAB_BACKUPS"	=>	"Säkerhetskopior",
"PLUGINS_NAV"	=>	"Plugins",
"TAB_SETTINGS"	=>	"Inställningar",
"TAB_SUPPORT"	=>	"Support",
"TAB_LOGOUT"	=>	"Logga ut",

	/* 
	 * For: sidebar-files.php
	 */
"BROWSE_COMPUTER"	=>	"Bläddra på din dator",
"UPLOAD"	=>	"Ladda upp",

	/* 
	 * For: sidebar-support.php
	 */
"SIDE_SUPPORT_LOG"	=>	"Support",
"SIDE_HEALTH_CHK"	=>	"Webbplatsens hälsokontroll",
"SIDE_DOCUMENTATION"	=>	"Wiki-dokumentation",
"SIDE_VIEW_LOG"	=>	"Visa logg",

	/* 
	 * For: sidebar-theme.php
	 */
"SIDE_VIEW_SITEMAP"	=>	"Visa webbplatskarta",
"SIDE_GEN_SITEMAP"	=>	"Generera webbplatskarta",
"SIDE_COMPONENTS"	=>	"Redigera komponenter",
"SIDE_EDIT_THEME"	=>	"Redigera tema",
"SIDE_CHOOSE_THEME"	=>	"Välj tema",

	/* 
	 * For: sidebar-pages.php
	 */
"SIDE_CREATE_NEW"	=>	"Skapa ny sida",
"SIDE_VIEW_PAGES"	=>	"Visa alla sidor",

	/* 
	 * For: sidebar-settings.php
	 */
"SIDE_GEN_SETTINGS"	=>	"Allmänna inställningar",
"SIDE_USER_PROFILE"	=>	"Användarprofil",

	/* 
	 * For: sidebar-backups.php
	 */
"SIDE_VIEW_BAK"	=>	"Visa säkerhetskopia av sida",
"SIDE_WEB_ARCHIVES"	=>	"Webbplatsarkiv",
"SIDE_PAGE_BAK"	=>	"Säkerhetskopior av sida",

	/* 
	 * For: error_checking.php
	 */
"ER_PWD_CHANGE"	=>	"Glöm inte att <a href=\"settings.php#profile\">ändra ditt lösenord</a> från det slumpmässigt genererade du nu har...",
"ER_BAKUP_DELETED"	=>	"Säkerhetskopian har raderats för <b>%s</b>",
"ER_REQ_PROC_FAIL"	=>	"Den begärda processen misslyckades",
"ER_YOUR_CHANGES"	=>	"Dina ändringar i <b>%s</b> har sparats",
"ER_HASBEEN_REST"	=>	"<b>%s</b> har återställts",
"ER_HASBEEN_DEL"	=>	"<b>%s</b> har raderats",
"ER_CANNOT_INDEX"	=>	"Du kan inte ändra URL:en för indexsidan",
"ER_SETTINGS_UPD"	=>	"Dina inställningar har uppdaterats",
"ER_OLD_RESTORED"	=>	"Dina gamla inställningar har återställts",
"ER_NEW_PWD_SENT"	=>	"Ett nytt lösenord har skickats till den angivna e-postadressen",
"ER_SENDMAIL_ERR"	=>	"Ett problem uppstod vid sändning av e-postmeddelandet. Vänligen försök igen",
"ER_FILE_DEL_SUC"	=>	"Filen har raderats",
"ER_PROBLEM_DEL"	=>	"Ett problem uppstod vid radering av filen",
"ER_COMPONENT_SAVE"	=>	"Dina komponenter har sparats",
"ER_COMPONENT_REST"	=>	"Dina komponenter har återställts",
"ER_CANCELLED_FAIL"	=>	"<b>Avbruten:</b> Denna uppdatering har avbrutits",

	/* 
	 * For: changedata.php
	 */
"CANNOT_SAVE_EMPTY"	=>	"Du kan inte spara en sida med en tom titel",
"META_DESC"	=>	"Meta-beskrivning",

	/* 
	 * For: template_functions.php
	 */
"FTYPE_COMPRESSED"	=>	"Komprimerad", //en filtyp
"FTYPE_VECTOR"	=>	"Vektor", //en filtyp
"FTYPE_FLASH"	=>	"Flash", //en filtyp
"FTYPE_VIDEO"	=>	"Video", //en filtyp
"FTYPE_AUDIO"	=>	"Ljud", //en filtyp
"FTYPE_WEB"	=>	"Webb", //en filtyp
"FTYPE_DOCUMENTS"	=>	"Dokument", //en filtyp
"FTYPE_SYSTEM"	=>	"System", //en filtyp
"FTYPE_MISC"	=>	"Övrigt", //en filtyp
"IMAGES"	=>	"Bilder",

	/* 
	 * For: login_functions.php
	 */
"FILL_IN_REQ_FIELD"	=>	"Vänligen fyll i alla obligatoriska fält",
"LOGIN_FAILED"	=>	"Inloggning misslyckades. Vänligen dubbelkolla användarnamn och lösenord",

	/* 
	 * For: Date Format
	 */
"DATE_FORMAT"	=>	"d. M Y", //vänligen håll kort
"DATE_AND_TIME_FORMAT"	=>	"d. F Y - H:i", //datum och tid

	/* 
	 * For: support.php
	 */
"WELCOME_MSG"	=>	"Tack för att du valde GetSimple som ditt innehållshanteringssystem!",
"WELCOME_P"	=>	"GetSimple gör det så enkelt som möjligt att hantera en webbplats med sitt förstklassiga användargränssnitt. Vi strävar efter att hålla systemet tillräckligt enkelt för alla att använda, men ändå kraftfullt nog för en utvecklare att aktivera alla nödvändiga funktioner.</p><p><strong>Några första steg som kan vara användbara:</strong></p>",
"GETTING_STARTED"	=>	"Kom igång",

	/* 
	 * For: image.php
	 */
"CURRENT_THUMBNAIL"	=>	"Nuvarande miniatyrbild",
"RECREATE"	=>	"återskapa",
"CREATE_ONE"	=>	"skapa en",
"IMG_CONTROl_PANEL"	=>	"Bildhanteringspanel",
"ORIGINAL_IMG"	=>	"Originalbild",
"CLIPBOARD_INSTR"	=>	"Markera allt",
"CREATE_THUMBNAIL"	=>	"Skapa miniatyrbild",
"CROP_INSTR_NEW"	=>	"<em>ctrl-B</em> eller <em>command-B</em> för kvadratisk",
"SELECT_DIMENTIONS"	=>	"Valda dimensioner",
"HTML_ORIG_IMG"	=>	"HTML för originalbild",
"LINK_ORIG_IMG"	=>	"Länk till originalbild",
"HTML_THUMBNAIL"	=>	"HTML för miniatyrbild",
"LINK_THUMBNAIL"	=>	"Länk till miniatyrbild",
"HTML_THUMB_ORIG"	=>	"HTML för miniatyrbild-till-bild",

	/* 
	 * For: plugins.php
	 */
"PLUGINS_MANAGEMENT"	=>	"Pluginhantering",
"PLUGINS_MANAGEMENT_INFO"	=>	"Vissa plugins kan kräva ytterligare js/css-skript för att fungera korrekt.<br>Se till att 'modernScript CE'-pluginet är aktiverat och kontrollera inställningarna.",
"PLUGINS_INSTALLED"	=>	"plugins installerade",
"PLUGIN_DISABLED"	=>	"Plugin inaktiverad",
"SHOW_PLUGINS"	=>	"Installerade plugins",
"PLUGIN_NAME"	=>	"Plugin",
"PLUGIN_DESC"	=>	"Beskrivning",
"PLUGIN_VER"	=>	"Version",
"PLUGIN_UPDATED"	=>	"Plugin uppdaterad",

	/***********************************************************************************
	 * SINCE Version 3.0
	***********************************************************************************/

	/* 
	 * For: setup.php
	 */
"ROOT_HTACCESS_ERROR"	=>	"Kunde inte skapa .htaccess i root! Vänligen kopiera <code>%s</code> till <code>.htaccess</code> och ändra <code>%s</code> till <code>%s</code>",
"REMOVE_TEMPCONFIG_ERROR" =>	"Kunde inte ta bort <code>%s</code>! Vänligen gör det manuellt.",
"MOVE_TEMPCONFIG_ERROR" =>	"Kunde inte döpa om <code>%s</code> till <code>%s</code>! Vänligen gör det manuellt.",
"KILL_CANT_CONTINUE"	=>	"Kan inte fortsätta. Vänligen rätta fel och försök igen.",
"REFRESH"	=>	"Uppdatera",
"BETA"	=>	"Beta / Senaste nytt",

	/*
	 * Misc Cleanup Work
	 */
	# new to 3.0 
"HOMEPAGE_DELETE_ERROR" =>	"Du kan inte radera din startsida", //deletefile
"NO_ZIPARCHIVE"	=>	"ZipArchive-utvidgningen är inte installerad. Kan inte fortsätta", //zip
"REDIRECT_MSG"	=>	"Om din webbläsare inte omdirigerar dig, klicka <a href=\"%s\">här</a>", //basic
"REDIRECT"	=>	"Omdirigera", //basic
"DENIED"	=>	"Nekad", //sitemap
"DEBUG_MODE"	=>	"FELSÖKNINGSLÄGE", //nav-include
"DOUBLE_CLICK_EDIT"	=>	"Dubbelklicka för att redigera", //components
"THUMB_SAVED"	=>	"Miniatyrbild sparad", //image
"EDIT_COMPONENTS"	=>	"Redigera komponenter", //components
"REQS_MORE_INFO"	=>	"För mer information om de nödvändiga modulerna, besök <a href=\"%s\" target=\"_blank\" >kravsidan</a>.", //install & health-check
"SYSTEM_UPDATE"	=>	"Systemuppdatering", // update.php
"AUTHOR"	=>	"Författare", //plugins.php
"ENABLE"	=>	"Aktivera", //plugins.php
"DISABLE"	=>	"Inaktivera", //plugins.php
"NO_THEME_SCREENSHOT"	=>	"Ditt tema har ingen förhandsvisning av skärmbild", //theme.php
"UNSAVED_INFORMATION"	=>	"Du är på väg att lämna denna sida och kommer att förlora all osparad information.", //edit.php
"BACK_TO_WEBSITE"	=>	"Tillbaka till webbplatsen", //index & resetpassword
"SUPPORT_FORUM"	=>	"Supportforum", //support.php
"FILTER"	=>	"Filtrera", //pages.php
"UPLOADIFY_BUTTON"	=>	"Ladda upp filer och/eller bilder...", //upload.php
"FILE_BROWSER"	=>	"Filhanterare", //filebrowser.php
"SELECT_FILE"	=>	"Välj fil", //filebrowser.php
"CREATE_FOLDER"	=>	"Skapa mapp", //upload.php
"THUMBNAIL"	=>	"Miniatyrbild", //filebrowser.php
"ERROR_FOLDER_EXISTS"	=>	"Mappen du försöker skapa finns redan", //upload.php
"FOLDER_CREATED"	=>	"Den nya mappen skapades: <b>%s</b>", //upload.php
"ERROR_CREATING_FOLDER" =>	"Ett fel uppstod vid skapandet av den nya mappen", //upload.php
"DELETE_FOLDER"	=>	"Radera mapp", //upload.php
"FILE_NAME"	=>	"Filnamn", //flere tr-overskriftsrader
"FILE_SIZE"	=>	"Storlek", //flere tr-overskriftsrader
"ARCHIVE_DATE"	=>	"Arkivdatum", //archive.php
"CKEDITOR_LANG"	=>	"sv", // edit.php ; ange CKEditor-språk, glöm inte att inkludera CKEditor-språkfil i översättnings-zip

	# new to 3.1 
"XML_INVALID"	=>	"Ogiltig XML", //template-functions.php
"XML_VALID"	=>	"Giltig XML",
"UPDATE_AVAILABLE"	=>	"Uppdatera till", //plugins.php
"STATUS"	=>	"Status", //plugins.php
"CLONE"	=>	"Klona", //edit.php
"CLONE_SUCCESS"	=>	"%s skapades", //pages.php
"COPY"	=>	"Kopiera", //pages.php
"CLONE_ERROR"	=>	"Ett problem uppstod vid kloning av <b>%s</b>",//pages.php
"AUTOSAVE_NOTIFY"	=>	'Sidan har autosparats kl', //edit.php
"MENU_MANAGER"	=>	'Menyhantering', //edit.php
"GET_PLUGINS_LINK"	=>	'Ladda ner fler plugins',
"SITEMAP_REFRESHED"	=>	"Din webbplatskarta har uppdaterats", //edit.php
"LOG_FILE_EMPTY"	=>	"Denna loggfil är tom", //log.php
"SHARE"	=>	"Dela", //footer.php
"NO_PARENT"	=>	"Ingen överordnad", //edit.php
"REMAINING"	=>	"tecken kvar", //edit.php
"NORMAL"	=>	"Normal", //edit.php
"ERR_CANNOT_DELETE"	=>	"Kan inte radera %s. Vänligen gör detta manuellt.", //common.php
"ADDITIONAL_ACTIONS"	=>	"Ytterligare åtgärder", //edit.php
"ITEMS"	=>	"objekt", //upload.php
"SAVE_MENU_ORDER"	=>	"Spara menyordning", //menu-manager.php
"MENU_MANAGER_DESC"	=>	"Dra och släpp menyalternativen tills du har den ordning du önskar, och klicka sedan på knappen <strong>'Spara menyordning'</strong>.", //menu-manager.php
"MENU_MANAGER_SUCCESS"	=>	"Den nya menyordningen har sparats", //menu-manager.php

	/* 
	 * For: api related pages
	 */
"API_ERR_MISSINGPARAM"	=>	'parameterdata saknas',
"API_ERR_BADMETHOD"	=>	'metoden %s existerar inte',
"API_ERR_AUTHFAILED"	=>	'autentisering misslyckades',
"API_ERR_AUTHDISABLED"	=>	'autentisering inaktiverad',
"API_ERR_NOPAGE"	=>	'begärd sida %s existerar inte',
"API_CONFIGURATION"	=>	'API-konfiguration',
"API_ENABLE"	=>	'Aktivera API',
"API_REGENKEY"	=>	'Återskapa nyckel',
"API_DISCLAIMER"	=>	"Genom att aktivera detta API ger du alla externa applikationer som har en kopia av din nyckel åtkomst till din webbplats data. <b>Dela endast denna nyckel med applikationer du litar på.</b>",
"API_REGEN_DISCLAIMER"	=>	"När du återskapar din API-nyckel måste du ange den nya nyckeln i alla externa applikationer som använder detta API för att ansluta till din webbplats.",
"API_CONFIRM"	=>	"ÄR DU SÄKER?",
	
	// salt-shaker
	"Security_Generator" 	=> 'CE Säkerhetssalt/Hash-generator',
	"More_info" 			=> 'Mer information finns i',
	"Wiki" 					=> 'Wiki',
	"Security_Notice" 		=> 'Säkerhetsmeddelande',
	"Tokens_are_never" 		=> 'Tokens visas aldrig och rensas omedelbart efter bearbetning.',
	"Password_Hash" 		=> 'Lösenordshash',
	"Custom_Salt_Hash" 		=> 'Anpassad Salt-hash',
	"Password_Hashing" 		=> 'Lösenordshashing',
	"Used_to_enhance" 		=> 'Används för att förbättra säkerheten för användarlösenord. Du måste återställa alla lösenord när detta har lagts till.',
	"Password_Token" 		=> 'Lösenordstoken',
	"Any_word" 				=> 'Vilket ord du än väljer...',
	"Random_string" 		=> 'Slumpmässig sträng inklusive tecken och symboler...',
	"System_Salt" 			=> 'Systemsalt',
	"Generate" 				=> 'Generera',
	"Security_Hashing" 		=> 'Säkerhetshashing',
	"enhance_system_wide" 	=> 'Används för att förbättra systemets säkerhet, inklusive:',
	"temporary_files" 		=> 'Kakor/tillfälliga filer, sessionsåterställning, CSRF-skydd, filuppladdningar, etc.',
	"Input_Token" 			=> 'Inmatningstoken',
	"Application_Salt" 		=> 'Applikationssalt',
	"Generate_Hashes" 		=> 'Generera Hashar',
	"Password_Hash_Results" => 'Resultat av lösenordshash',
	"hidden" 				=> 'dold',
	"SHA1_of_Salt" 			=> 'SHA1 av Salt',
	"Your_Hash" 			=> 'Din \'GSLOGINSALT\'-hash',
	"hash_copied" 			=> 'hash kopierad!',
	"Remain_logged" 		=> 'Förbli inloggad på ditt administratörskonto.',
	"Add_hash_GSLOGINSALT" 	=> 'Lägg till den nya hashen i ditt \'GSLOGINSALT\'-fält i gsconfig.php.',
	"Update_all" 			=> 'Uppdatera alla användarlösenord.',
	"Custom_Salt" 			=> 'Resultat av anpassad salt-hash',
	"SHA1_of_Application" 	=> 'SHA1 av Applikationssalt',
	"Your_Custome_Hash" 	=> 'Din \'GSUSECUSTOMSALT\'-hash',
	"Add_hash_GSUSECUSTOMSALT" 	=> 'Lägg till den nya hashen i ditt \'GSUSECUSTOMSALT\'-fält i gsconfig.php.',
	"Clear_cookies" 		=> 'Rensa kakor.',

	/*
	 * Default transliteration
	 */
	"TRANSLITERATION" 		=> [
		// Roman
		'á'=>'a', 'é'=>'e', 'í'=>'i', 'ó'=>'o', 'ú'=>'u',
		'Á'=>'a', 'É'=>'e', 'Í'=>'i', 'Ó'=>'o', 'Ú'=>'u',
		'à'=>'a', 'è'=>'e', 'ì'=>'i', 'ò'=>'o', 'ù'=>'u',
		'À'=>'a', 'È'=>'e', 'Ì'=>'i', 'Ò'=>'o', 'Ù'=>'u',
		'ä'=>'a', 'ë'=>'e', 'ï'=>'i', 'ö'=>'o', 'ü'=>'u',
		'Ä'=>'a', 'Ë'=>'e', 'Ï'=>'i', 'Ö'=>'o', 'Ü'=>'u',
		'â'=>'a', 'ê'=>'e', 'î'=>'i', 'ô'=>'o', 'û'=>'u',
		'Â'=>'a', 'Ê'=>'e', 'Î'=>'i', 'Ô'=>'o', 'Û'=>'u',
		'ñ'=>'n', 'ç'=>'c',
		'Ñ'=>'n', 'Ç'=>'c',
		'¿'=>'', '¡'=>'',
		// special Czech chars with diacritics (except some)
		"ě"=>"e","Ě"=>"E","š"=>"s","Š"=>"S","č"=>"c",
		"Č"=>"c","ř"=>"r","Ř"=>"r","ž"=>"z","Ž"=>"z",
		"ý"=>"y","Ý"=>"y",
		"ů"=>"u","Ů"=>"u","ť"=>"t","Ť"=>"t",
		"ď"=>"d","Ď"=>"d","ň"=>"n","Ň"=>"n",
		//special Slovakian chars with diacritics (except some)
		"ĺ"=>"l","ľ"=>"l","ŕ"=>"r", 
		"Ĺ"=>"l","Ľ"=>"L","Ŕ"=>"r",
		// Polish
		"Ą"=>"a","Ć"=>"c","Ę"=>"e",
		"Ł"=>"L","Ń"=>"n","Ó"=>"o",
		"Ś"=>"s","Ź"=>"z","Ż"=>"z",
		"ą"=>"a","ć"=>"c","ę"=>"e",
		"ł"=>"l","ń"=>"n","ó"=>"o",
		"ś"=>"s","ź"=>"z","ż"=>"z",
		// Russian
		"А"=>"a","Б"=>"b","В"=>"v",
		"Г"=>"g","Д"=>"d","Е"=>"e","Ё"=>"yo","Ж"=>"zh",
		"З"=>"z","И"=>"i","Й"=>"j","К"=>"k","Л"=>"l",
		"М"=>"m","Н"=>"n","О"=>"o","П"=>"p","Р"=>"r",
		"С"=>"s","Т"=>"t","У"=>"u","Ф"=>"f","Х"=>"h",
		"Ц"=>"c","Ч"=>"ch","Ш"=>"sh","Щ"=>"shh","Ъ"=>"'",
		"Ы"=>"y","Ь"=>"","Э"=>"e","Ю"=>"yu","Я"=>"ya",
		"а"=>"a","б"=>"b","в"=>"v","г"=>"g","д"=>"d",
		"е"=>"e","ё"=>"yo","ж"=>"zh","з"=>"z","и"=>"i",
		"й"=>"j","к"=>"k","л"=>"l","м"=>"m","н"=>"n",
		"о"=>"o","п"=>"p","р"=>"r","с"=>"s","т"=>"t",
		"у"=>"u","ф"=>"f","х"=>"h","ц"=>"c","ч"=>"ch",
		"ш"=>"sh","щ"=>"shh","ъ"=>"","ы"=>"y","ь"=>"",
		"э"=>"e","ю"=>"yu","я"=>"ya",
		// Scandinavian
		"æ"=>"a","Æ"=>"a","å"=>"a","Å"=>"a","ä"=>"a","Ä"=>"a","ø"=>"a","Ø"=>"a","ö"=>"o","Ö"=>"o"
	],

	"X" 					=> "not translated",

	/*
	 * Additions for 3.1
	 */
	"DEBUG_CONSOLE"			=>	"Debug Console",

	/*
	 * New for 3.3.23
	 */
	 
	// pages.php
	"IS_TEMPLATE"				=>	"Mall",
	"IN_MENU"					=>	"I meny",
	 
	// Token based password reset
	"Click_the_link"            => "Klicka på länken nedan för att ange ett nytt lösenord.",
	"This_link_expires"         => "Den här länken upphör att gälla om 1 timme och kan endast användas en gång.",

	"Reset_link_expired"        => "Återställningslänken har gått ut. Begär en ny.",
	"Invalid_already_used"      => "Ogiltig eller redan använd återställningslänk.",
	"must_be_8_characters"      => "Lösenordet måste vara minst 8 tecken långt.",
	"Passwords_do_not_match"    => "Lösenorden matchar inte.",
	"Enter_and_confirm"         => "Ange och bekräfta ditt nya lösenord.",
	"New_Password"              => "Nytt lösenord",
	"Confirm_New_Password"      => "Bekräfta nytt lösenord",
	"Set_New_Password"          => "Ange nytt lösenord",
	
	// SMTP settings
	"SMTP_OPTIONAL"				=> "E-postleverans (valfritt)",
	"SMTP_SETUP_DESC"			=> "Konfigurera SMTP nu för att använda det för installationsbekräftelsen och alla framtida e-postmeddelanden. Du kan även aktivera det senare under Inställningar.",
	
	"SMTP_SETTINGS"				=> "E-post / SMTP",
	"SMTP_SETTINGS_DESC"		=> "Konfigurera SMTP för utgående e-post. Låt det vara inaktiverat för att använda serverns standardfunktion PHP mail().",
	
	"SMTP_ENABLE"				=> "Aktivera SMTP",
	"SMTP_HOST"					=> "SMTP-värd",
	"SMTP_PORT"					=> "Port",
	"SMTP_ENCRYPTION"			=> "Kryptering",
	"SMTP_ENC_NONE"				=> "Ingen",
	"SMTP_USERNAME"				=> "Användarnamn",
	"SMTP_PASSWORD"				=> "Lösenord",
	"SMTP_PASS_PLACEHOLDER"		=> "(oförändrat)",
	"SMTP_FROM_EMAIL"			=> "Avsändarens e-post",
	"SMTP_FROM_NAME"			=> "Avsändarnamn",
	"SMTP_TEST_LABEL"			=> "Testa anslutning",
	"SMTP_TEST_BTN"				=> "Skicka testmeddelande",
	"SMTP_TEST_SENDING"			=> "Skickar...",
	
	"SMTP_VERIFY_PEER"			=> "Verifiera SSL-certifikat",
	"SMTP_VERIFY_PEER_DESC"		=> "Inaktivera endast för lokal utveckling med självsignerade certifikat. Låt alltid vara aktiverat på produktionsservrar.",
	
	"SMTP_TEST_ERROR"			=> "Begäran misslyckades",
	"SMTP_TEST_ERROR_CSRF"		=> "Säkerhetskontrollen misslyckades. Ladda om sidan och försök igen.",
	"SMTP_TEST_NOT_CONFIGURED"	=> "SMTP är inte aktiverat. Spara först dina inställningar.",
	"SMTP_TEST_NO_RECIPIENT"	=> "Ingen giltig e-postadress hittades för ditt konto.",
	"SMTP_TEST_SUBJECT"			=> "GetSimple CMS CE SMTP-test",
	"SMTP_TEST_BODY"			=> "Detta är ett testmeddelande från GetSimple CMS CE. <br>Om du har mottagit det fungerar dina SMTP-inställningar korrekt.",
	"SMTP_TEST_SUCCESS"			=> "Testmeddelande skickat till %s",
	"SMTP_TEST_FAILED"			=> "Skickandet misslyckades. Kontrollera felsökningsutdata nedan för mer information.",
	
	"CHOOSE_ADMIN_THEME_PLUGIN" => "Välj tillägg för administratörstema",
	"MASSIVEADMIN" 				=> "MassiveAdmin (Klassiskt administrationstema)",
	"SIMPLEPRESS" 				=> "SimplePress (Modernt administrationstema)",
	
	"STORAGE_BACKEND" 			=> "Lagringssystem",
	"STORAGE_MODE" 				=> "Aktuellt lagringsläge",
	"STORAGE_XML" 				=> "XML-filer (standard, full kompatibilitet med tillägg)",
	"STORAGE_SQLITE" 			=> "SQLite3-databas",
	"STORAGE_APPLY" 			=> "Tillämpa",
	"STORAGE_HINT" 				=> "Vid byte till SQLite3 behålls en XML-kopia på disken för kompatibilitet med tillägg. Standardläget XML bevarar full kompatibilitet med alla tillägg.",
	"STORAGE_SWITCHED_SQLITE" 	=> "Bytte till SQLite3. %s filer migrerades till databasen.",
	"STORAGE_SWITCHED_XML" 		=> "Bytte till lagring i XML-filer.",
	"STORAGE_ERR_TOKEN" 		=> "Ogiltig säkerhetstoken.",
	"STORAGE_ERR_SQLITE" 		=> "SQLite3-tillägget är inte tillgängligt.",
	"STORAGE_ERR_WRITE" 		=> "Det gick inte att uppdatera gsconfig.php.",

];

?>