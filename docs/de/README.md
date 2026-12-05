# Roborock Staubsauger Roboter
[![Version](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)

Modul für Symcon ab Version 8.1

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)  
2. [Voraussetzungen](#2-voraussetzungen)  
3. [Installation](#3-installation)  
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)  
6. [Anhang](#6-anhang)  

## 1. Funktionsumfang

Mit dem Modul ist es möglich, einen [Roborock](https://www.roborock.com/ "Roborock") Staubsauger-Roboter (Xiaomi) von Symcon aus zu steuern. 

### Funktionen:  

 - Start / Stop / Pause der Saugfunktion 
 - Punktreinigung
 - Zurückfahren an die Aufladestation
 - Timer anzeigen und setzen
 - Einstellen von Saugleistung und Wassermenge
 - Lokalisieren des Saugers
 - Do not Disturb Mode (DND) ein-/ausschalten und Zeiten einstellen
 - Kartenwechsel (Stockwerk)
 - Raumreinigung
 - Reinigungsauftrag definieren
 - Anzeige von:
    - gereinigte Fläche
    - Summe gereinigte Fläche
    - Reinigungszeit
    - Summe der Reinigungszeit
    - Batterieleistung
    - Anzahl der Reinigungen
    - Übersicht der letzten Reinigungen
    - Ansicht des Status der Verbrauchsmaterialien
    - Seriennummer
    - Hardware Version
    - Firmware Version
    - SSID vom verbundenen WLAN
    - lokale IP Adresse
    - Modellbezeichnung
    - MAC
    - Zeitzone
	  

## 2. Voraussetzungen

- Symcon 8.1
- Roborock Staubsauger-Roboter (Xiaomi)
- Das Gerät muss in der **Xiaomi Home App** (nicht Roborock App(!)) angelernt sein.

## 3. Installation

### a. Laden des Moduls

Das Modul wird über den Modul Store geladen (Modulname: Roborock). Alternativ kann es auch über das Modul Control (URL: https://github.com/bumaas/IPSymconRoborock) eingebunden werden.

### b. Einrichtung in IPS

In Symcon nun _Instanz hinzufügen_ auswählen unter der Kategorie, unter der man die Instanz hinzufügen will, und _Roborock_ auswählen.

![AddInstance](img/Roborock_add_instance.png "Add Instance")

Es öffnet sich das Konfigurationsformular. Hier ist anzugeben:
 - IP-Adresse des Saugers
 - Logindaten für das Xiaomi Konto 

Optional können die Statusvariablen ausgewählt werden sowie Pushnachrichten definiert werden.

Hinweis: Wenn Xiaomi eine Zwei-Faktor-Authentifizierung verlangt, erscheint ein Verifizierungs-Pop-up. Dort den Code per E-Mail/SMS anfordern und eingeben, dann wird der Login fortgesetzt.

Im Expertenbereich kann das Aktualisierungsintervall (Standard ist 60 s, Minimum 10 s) modifiziert werden. Es sollte nicht zu niedrig gesetzt werden, da die Kommunikation mit dem Gerät recht langsam ist; bei Anbindung über die Cloud dauert ein kompletter Aktualisierungszyklus schnell mehrere Sekunden pro Abruf, daher wird dort ein Intervall von mindestens 60 s empfohlen. Zudem kann ein abweichender Server angegeben werden, von dem das Token bezogen werden soll. Für China kann 'cn' angegeben werden, oder er kann leer gelassen werden. Standard ist 'de'.

Antwortet der Sauger beim Speichern oder nach einem Neustart von Symcon nicht (z. B. weil sein WLAN gerade schläft), zeigt die Instanz den Status _Der Sauger antwortet nicht_ (206). Das Modul versucht es dann bei jeder Aktualisierung erneut und wechselt von selbst auf „aktiv“, sobald der Sauger wieder antwortet.

Jeder Wechsel in einen Fehlerstatus steht einmal als Warnung im Meldungsfenster, mit der Ursache und dem nächsten Schritt (etwa die falsche IP-Adresse oder fehlende Xiaomi-Kontodaten); die Rückkehr auf „aktiv“ wird als Meldung vermerkt.

Wird eine Statusvariable geschaltet (Visualisierung, Skript mit `RequestAction`), geht der Befehl sofort an den Sauger, und das Schalten wartet auf seine Antwort (meist wenige Sekunden). Ein ungültiger Wert wird mit den erlaubten Werten abgelehnt, ohne dass etwas an den Sauger geht; antwortet der Sauger nicht oder lehnt er den Befehl ab, kommt eine Fehlermeldung zurück.

Neben den HTML-Tabellen „Wartung“ und „Reinigungsaufzeichnungen“ legt das Modul je eine Klartext-Variable an („Wartung (Text)“, „Reinigungsaufzeichnungen (Text)“), die Skripte, Sprachassistenten und KI-Assistenten besser lesen können. Die Variablen „Aktuelle Koordinaten“ und „Fernbedienung“ (Joystick) früherer Versionen versorgt das Modul nicht mehr. Ist eine davon noch da, nennt das Konfigurationsformular sie, und der Knopf „Veraltete Variablen löschen“ entfernt sie nach einer Rückfrage. Kartennamen aus der App werden auf 40 Zeichen gekürzt.

Die Variable „Letzte Reinigung“ (Ident `last_cleaning`) enthält die jüngste Reinigung als JSON-Objekt, zum Beispiel `{"start":1796289742,"end":1796290396,"duration":654,"area":9.9925,"error":0,"completed":true}`. `start` und `end` sind Unix-Zeitstempel, `duration` ist die vom Sauger gemeldete Reinigungsdauer in Sekunden (sie kann kürzer sein als `end` minus `start`), `area` die Fläche in m², `error` der Fehlercode des Saugers (0 heißt kein Fehler), und `completed` sagt, ob die Reinigung abgeschlossen wurde. Das Modul schreibt den Wert einmal je Reinigung. Die Variable wird versteckt angelegt, weil ihr Inhalt für Skripte und das Archiv gedacht ist; in der Visualisierung erscheint sie erst, wenn man sie einblendet. Tabelle und Klartext zeigen nur die letzten fünf Reinigungen; für einen längeren Verlauf die Archivierung dieser Variable einschalten, das Archiv hält dann einen Eintrag je Reinigung. Ergänzt der Sauger einen Datensatz kurz nach dem Reinigungsende noch, folgt ein zweiter Eintrag mit demselben `start`.

Im Aktionsbereich des Formulars können die Statusvariablen getestet werden ("Testbereich"). 

Unter "Raumnamen ändern" (sichtbar, wenn die Statusvariablen für einen _Reinigungsauftrag_ ausgewählt wurden) können die in der Xiaomi App definierten Räume übernommen und anschließend die Räume mit Namen versehen werden. Leider gibt es bislang keinen (mir) bekannten Weg, die Namen auszulesen.
<br>Zusätzlich lassen sich über _ignorieren_ auch Räume von der Raumauswahl ausschließen.
![RoomNames](img/RoomNames.png "Raumnamen ändern")
Hinweis: beim Einlesen werden immer die Räume der aktuell geladenen Karte eingelesen.

Falls die Statusvariable _Kartenbild_ ausgewählt wurde, werden zusätzliche Funktionen zum Holen der Karte und zum Anzeigen angeboten.
Mit _Karte herunterladen (Bild)_ und _Karte herunterladen (Rohdaten)_ lässt sich die zuletzt geholte Karte als PNG bzw. als Rohdatei (`.gz`, so wie sie die Xiaomi-Cloud liefert) speichern. Die Rohdatei hilft bei der Fehlersuche, etwa wenn ein neues Modell oder eine neue Firmware Kartenbestandteile liefert, die das Modul noch nicht kennt — bitte dann beide Dateien an den Fehlerbericht hängen.

Teppich-Zonen, wie sie etwa ein Qrevo in der Karte führt, zeichnet das Modul braun ein. Neue, dem Modul unbekannte Kartenbestandteile werden je Instanz einmal als Warnung ins Meldungsfenster geschrieben, danach nur noch im Debug.

**Reinigungsauftrag definieren**

Falls die Option _Reinigungsauftrag_ gewählt wurde, werden die notwendigen Variablen und Profile zum Absetzen eines umfangreichen Reinigungsauftrages zur Verfügung gestellt.

Beispiel einer Darstellung im Webfront:
![CleaningOrder](img/CleaningOrder.png "Reinigungsauftrag")


## 4. Funktionsreferenz

### Roborock Staubsauger Roboter:

Für alle Funktionen gilt: der Parameter _$InstanceID_ ist die __*ObjektID*__ der Roborock Instanz

**Entfallen mit Version 2.4** (waren seit Langem defekt): `Roborock_Get_Fan_Power`, `Roborock_Get_Water_Quantity_Control` — stattdessen die Statusvariablen „Saugleistung“ und „Wassermenge“ lesen bzw. per `RequestAction` schalten; `Roborock_SetSoundLevel` — stattdessen die Statusvariable „Lautstärke“; `Roborock_GetTimezone` — die Statusvariable „Zeitzone“; `Roborock_GetCleanRecordMap` und `Roborock_SetTimezoneEurope` ersatzlos (funktionierten nicht); die Timer-Funktionen `Roborock_Set_Timer`, `Roborock_EnableTimer`, `Roborock_DisableTimer`, `Roborock_DeleteTimer`, `Roborock_Get_Timer_Details` samt der Option „Timer Details“ — Zeitpläne bitte in der Xiaomi- bzw. Roborock-App einrichten.

 _**Startet den Reinigungsvorgang**_
  
 ```php
 Roborock_Start($InstanceID);
 ```   
 
 _**Startet die Reinigung eines Raumes**_
  
 ```php
 Roborock_Start_Segment_Clean(int $InstanceID, int $segmentId);
 ```   
  
 $segmentId: ID des zu reinigenden Raumes

_**Startet die Reinigung einer Liste von Räumen**_

 ```php
 Roborock_Start_Segment_Clean_Ex(int $InstanceID, string $segmentIdsJson);
 ```   

Es kann entweder eine JSON kodierte Liste der zu reinigenden Räume (Segmente) angegeben werden
```
$segmentIdsJson = json_encode ([16, 17, 18]);
```

oder es kann zusätzlich eine Anzahl an Wiederholungen mitgegeben werden
```php
$segmentIdsJson = json_encode ([['segments' => [16, 17, 18], 'repeat' => 2]]);
```

Die vorhandenen Räume lassen sich über die Funktion Roborock_Get_Room_Mapping ermitteln.

_**Liste von Räumen holen**_

 ```php
 Roborock_Get_Room_Mapping(int $InstanceID): array;
 ```   

 _**Stoppt den Reinigungsvorgang**_
  
 ```php
 Roborock_Stop($InstanceID);
 ```   
 
  _**Pausiert den Reinigungsvorgang**_
   
 ```php
 Roborock_Pause($InstanceID);
 ```   
  
  _**Fährt zum Aufladen zur Ladestation**_
    
 ```php
 Roborock_Charge($InstanceID);
 ```   
  
 _**Weist den Sauger an sich mit einem Sound zur Lokalisierung zu melden**_
    
 ```php
 Roborock_Locate($InstanceID);
 ```   
   
 _**Startet eine Reinigung um den Standort des Saugers**_
    
 ```php
 Roborock_CleanSpot($InstanceID);
 ```   
   
  _**Liest den Status vom Roborock aus**_
     
 ```php
 Roborock_Get_State($InstanceID): array;
 ```   
  Gibt zurück:
 - Batterieladung
 - Reinigungsfläche
 - Reinigungszeit
 - DND Status
 - Lüfterleistung
  
 _**Seriennummer des Roborock**_
      
 ```php
 Roborock_Get_Serial_Number($InstanceID): string;
 ```   
     
 _**Liest Zustand der Verbrauchsgegenstände aus**_
       
 ```php
 Roborock_Get_Consumables($InstanceID): array;
 ```   
 
 _**Liest Zusammenfassung der Reinigung aus**_
        
  ```php
  Roborock_GetCleanSummary($InstanceID): array;
  ```   
  
 _**Liest Status Do Not Disturb Mode aus**_ (Rückgabe `enabled`, `start`, `end`)
          
 ```php
 Roborock_Get_DND_Mode($InstanceID): array;
 ```   

 _**Liest die am Sauger eingestellte Lautstärke aus**_ (0 bis 100, `false`, wenn der Sauger nicht antwortet)

 ```php
 Roborock_Get_SoundVolume($InstanceID): int|false;
 ```
 
_**Zum Zurücksetzen der Verbrauchsmaterialien**_
```php
Roborock_Reset_Filter($InstanceID);
Roborock_Reset_Mainbrush($InstanceID);
Roborock_Reset_Sidebrush($InstanceID);
Roborock_Reset_Sensors($InstanceID);
```

## 5. Konfiguration:

### Eigenschaften:

| Eigenschaft |   Typ   | Standardwert |                    Funktion                    |
|:-----------:|:-------:|:------------:|:----------------------------------------------:|
|    host     | string  |              |  IP Adresse des Roborock Staubsauger Roboters  |
|    token    | integer |              | Token aus der MI App, Länge 32 oder 96 Zeichen |






## 6. Anhang

###  a. Funktionen:

#### Roborock Staubsauger Roboter:

 _**Startet den Reinigungsvorgang**_
  
 ```php
 Roborock_Start($InstanceID);
 ```   
 
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
	
 _**Stoppt den Reinigungsvorgang**_
  
 ```php
 Roborock_Stop($InstanceID);
 ```   
 
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
 
 _**Pausiert den Reinigungsvorgang**_
   
 ```php
 Roborock_Pause($InstanceID);
 ```   
  
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
  
 _**Fährt zum Aufladen zur Ladestation**_
    
 ```php
 Roborock_Charge($InstanceID);
 ```   
   
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
   
 _**Weist den Sauger an sich mit einem Sound zur Lokalisierung zu melden**_
    
 ```php
 Roborock_Locate($InstanceID);
 ```   
   
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz

 _**Startet eine Reinigung um den Standort des Saugers**_
    
 ```php
 Roborock_CleanSpot($InstanceID);
 ```   
   
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
 
 
 _**Liest den Status vom Roborock aus**_
     
 ```php
 Roborock_Get_State($InstanceID);
 ```   
    
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz  
 
 Gibt zurück:
 - Batterieladung
 - Reinigungsfläche
 - Reinigungszeit
 - DND Status
 - Lüfterleistung
  
 _**Seriennummer des Roborock**_
      
 ```php
 Roborock_Get_Serial_Number($InstanceID): string;
 ```   
     
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz  
   
 _**Liest Zustand der Verbrauchsgegenstände aus**_
       
 ```php
 Roborock_Get_Consumables($InstanceID): array;
 ```   
      
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz  
 
 _**Liest Zusammenfassung der Reinigung aus**_
        
  ```php
  Roborock_GetCleanSummary($InstanceID): array;
  ```   
       
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
  
 _**Liest Status Do Not Disturb Mode aus**_ (Rückgabe `enabled`, `start`, `end`)
          
 ```php
 Roborock_Get_DND_Mode($InstanceID): array;
 ```   

 _**Liest die am Sauger eingestellte Lautstärke aus**_ (0 bis 100, `false`, wenn der Sauger nicht antwortet)

 ```php
 Roborock_Get_SoundVolume($InstanceID): int|false;
 ```
         
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz     

 _**Stellt die Saugleistung des Staubsaugerroboters ein**_
          
 ```php
 Roborock_Set_Fan_Power(integer $InstanceID, integer $fanPowerValue);
 ```   
         
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz

 Parameter _$fanPowerValue_ ein Wert aus den Optionen der Statusvariable „Saugleistung“; die Stufen hängen vom Modell ab (beim S6 MaxV etwa 101 bis 105). Besser die Statusvariable per `RequestAction` schalten: Dort wird der Wert geprüft.

_**Reinigt in der Zone der angegebenen Koordinaten**_
          
 ```php
 Roborock_ZoneClean(integer $InstanceID, integer $lower_left_corner_x, integer $lower_left_corner_y, integer $upper_right_corner_x, integer $upper_right_corner_y, integer $passes);
 ```   
         
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz 
 
 Parameter _$lower_left_corner_x_ __X-Koordinate der linken unteren Ecke__ der Reinigungszone (Rechteck)
 
 Parameter _$lower_left_corner_y_ __Y-Koordinate der linken unteren Ecke__ der Reinigungszone (Rechteck)
   
 Parameter _$upper_right_corner_x_ __X-Koordinate der oberen rechten Ecke__ der Reinigungszone (Rechteck)
 
 Parameter _$upper_right_corner_y_ __Y-Koordinate der oberen rechten Ecke__ der Reinigungszone (Rechteck)
 
 Parameter _$number_ __Anzahl der Reinigungen__ 
 
 _**Reinigt mehrere Zonen mit den angegebenen Koordinaten**_
 
  ```php
  Roborock_ZoneCleanMulti(integer $InstanceID, string $zonesJson);
  ```   
          
  Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz 
  
  Parameter _$zonesJson_ __JSON String__ mit mehreren Zonen
  
  Beispiel:
  
  _Zone 1:_
  
  Parameter _$lower_left_corner_x_ __X-Koordinate der linken unteren Ecke__ der Reinigungszone (Rechteck)
  
  Parameter _$lower_left_corner_y_ __Y-Koordinate der linken unteren Ecke__ der Reinigungszone (Rechteck)
    
  Parameter _$upper_right_corner_x_ __X-Koordinate der oberen rechten Ecke__ der Reinigungszone (Rechteck)
  
  Parameter _$upper_right_corner_y_ __Y-Koordinate der oberen rechten Ecke__ der Reinigungszone (Rechteck)
  
  Parameter _$number_ __Anzahl der Reinigungen__ 
  
  _Zone 2:_
  
  Parameter _$lower_left_corner_x1_ __X-Koordinate der linken unteren Ecke__ der Reinigungszone (Rechteck)
  
  Parameter _$lower_left_corner_y1_ __Y-Koordinate der linken unteren Ecke__ der Reinigungszone (Rechteck)
    
  Parameter _$upper_right_corner_x1_ __X-Koordinate der oberen rechten Ecke__ der Reinigungszone (Rechteck)
  
  Parameter _$upper_right_corner_y1_ __Y-Koordinate der oberen rechten Ecke__ der Reinigungszone (Rechteck)
  
  Parameter _$number1_ __Anzahl der Reinigungen__ 
 
   ```php
   $InstanceID = 12345;
   $zonesJson = [
   [$lower_left_corner_x, $lower_left_corner_y, $upper_right_corner_x, $upper_right_corner_y, $passes],
   [$lower_left_corner_x1, $lower_left_corner_y1, $upper_right_corner_x1, $upper_right_corner_y1, $passes1]
   ];
   $zonesJson = json_encode($zonesJson);
   Roborock_ZoneCleanMulti($InstanceID, $zonesJson);
   ```   
  
_**Fährt zu den angegebenen Koordinaten**_
          
 ```php
 Roborock_GotoTarget(integer $InstanceID, integer $xMillimeter, integer $yMillimeter);
 ```   
         
 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz
 
 Parameter _$xMillimeter_ __*X-Koordinate*__ der Zielposition
 
 Parameter _$yMillimeter_ __*Y-Koordinate*__ der Zielposition 

Hinweis: Eine Einheit entspricht etwa einem Millimeter. Die Ladestation liegt meist nahe 25500/25500 (in der Karte eines S6 MaxV etwa bei 25212/25589).

_**Bewegt den Sauger per Fernsteuerung**_

 ```php
 Roborock_Move_Direction(integer $InstanceID, integer $rotation, integer $velocity, integer $durationMs = 1000): array|bool;
 ```

 Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz

 Parameter _$rotation_ Drehung von -100 bis 100

 Parameter _$velocity_ Geschwindigkeit von 0 bis 100

 Parameter _$durationMs_ Fahrdauer in Millisekunden

Hinweis: Die Funktion stammt aus älteren Versionen und ist an aktuellen Modellen nicht geprüft.

_**Holt die Karte**_

 ```php
 Roborock_GetMap(integer $InstanceID): bool;
 ```   

Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz

_**Selbsttest ohne Wirkung**_ — prüft Konfiguration, Token, Xiaomi-Konto, I/O-Instanz, Erreichbarkeit und Modell des Saugers, Aktualisierung und Karte und liefert das Ergebnis als Text: je Prüfung eine Zeile mit ✔ (in Ordnung), ✘ (Störung, mit dem nächsten Schritt) oder – (Hinweis). Verändert weder Status noch Variablen; an den Sauger geht höchstens eine lesende Anfrage. Der erste Schritt, wenn etwas nicht funktioniert.

 ```php
 Roborock_RunSelfTest(integer $InstanceID): string;
 ```   

Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz

_**Liefert die Rohdaten der zuletzt geholten Karte**_ (gz-Datei, base64-kodiert; leer, solange seit dem Laden des Moduls keine Karte geholt wurde)

 ```php
 Roborock_GetMapRawData(integer $InstanceID): string;
 ```   

Parameter _$InstanceID_ __*ObjektID*__ der Roborock Instanz



###  b. GUIDs und Datenaustausch:

#### Roborock:

GUID: `{E65614FB-B37A-219A-4876-E5676C948C33}` 

### c. Quellen

[OpenMiHome](https://github.com/OpenMiHome/mihome-binary-protocol/blob/master/doc/PROTOCOL.md "OpenMiHome") _Wolfgang Frisch_ (GPLv3)

[Dustcloud](https://github.com/dgiese/dustcloud-documentation "Dustcloud") _Dennis Giese_ & _Daniel Wegemer_ (GPLv3)
