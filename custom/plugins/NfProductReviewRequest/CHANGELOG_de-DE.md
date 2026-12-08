# 1.0.2
- Fatal Error auf Shopware 6.7: MailRecipientStruct kommt aus EventData

# 1.0.1
- Die Mailvorschau findet die Variable productReviewLinks
- Die Mailvorlage nutzt productReviewLinks|default([])

# 1.0.0
- Newsletter-Checkbox auf der Bestellabschlussseite
- Bewertungsmail nur, wenn der Newsletter akzeptiert wurde
- Wartezeit startet beim ersten Erreichen des Versandstatus Versendet
- Nach den konfigurierten Tagen wird der Flow „Produktbewertung einfordern“ ausgelöst
- Mailvorlage mit Link zur Bewertungsform auf der Produktseite
- Flow, Mailvorlage und Warteschlange werden bei der Installation angelegt
