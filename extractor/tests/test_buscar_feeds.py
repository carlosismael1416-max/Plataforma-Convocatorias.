import unittest

from app.descubrimiento.buscar_feeds import canales_anunciados, leer_entradas


class BuscarFeedsTest(unittest.TestCase):
    def test_lee_rss_y_atom(self):
        rss = b"""<?xml version="1.0"?><rss version="2.0"><channel>
            <item><title>Convocatoria Hackathon 2026</title><link>https://ejemplo.edu.mx/hackathon-2026</link><pubDate>Mon, 30 Nov 2026 10:00:00 GMT</pubDate></item>
        </channel></rss>"""
        atom = b"""<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom">
            <entry><title>Premio estatal</title><link rel="alternate" href="https://ejemplo.edu.mx/premio"/><updated>2026-11-30</updated></entry>
        </feed>"""
        self.assertEqual(leer_entradas(rss)[0]["url"], "https://ejemplo.edu.mx/hackathon-2026")
        self.assertEqual(leer_entradas(atom)[0]["titulo"], "Premio estatal")

    def test_rechaza_xml_peligroso_y_canales_de_otro_sitio(self):
        bomba = b"""<?xml version="1.0"?><!DOCTYPE r [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;&a;">]><rss><channel><item><title>&b;</title><link>https://x.mx/a</link></item></channel></rss>"""
        self.assertEqual(leer_entradas(bomba), [])

        html = """<html><head>
            <link rel="alternate" type="application/rss+xml" href="/feed/">
            <link rel="alternate" type="application/rss+xml" href="/comments/feed/">
            <link rel="alternate" type="application/rss+xml" href="https://otro.com/feed">
        </head></html>"""
        self.assertEqual(canales_anunciados(html, "https://www.ejemplo.edu.mx/"), ["https://www.ejemplo.edu.mx/feed/"])


if __name__ == "__main__":
    unittest.main()
