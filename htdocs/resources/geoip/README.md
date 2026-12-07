# The geocoding database

`GeoLite2-Country.mmdb.gz` is the **GeoLite2 country database** by
MaxMind -- the file that turns an IP address into a country.

It is what the audience analytics use: a play is recorded with the
country the listener is in, so an artist can see where their listeners
are. Only the COUNTRY is resolved -- the city comes from the proxy (a
header), never from the database.

## Where it comes from

```
https://github.com/wp-statistics/GeoLite2-Country/raw/refs/heads/master/GeoLite2-Country.mmdb.gz
```

The file is committed so a fresh checkout can geocode without a setup
step. To refresh it, download it again and replace the file:

```bash
curl -sSL -o resources/geoip/GeoLite2-Country.mmdb.gz \
    https://github.com/wp-statistics/GeoLite2-Country/raw/refs/heads/master/GeoLite2-Country.mmdb.gz
```

The application never reads the compressed file directly: it unpacks
it once into `storage/app/geoip/GeoLite2-Country.mmdb` and reads that
(the MaxMind reader wants an uncompressed database).

## The attribution

MaxMind asks every user of the GeoLite2 database to say where it came
from. The stats page carries the credit, and so does this file:

> This product includes GeoLite2 data created by MaxMind.

The GeoLite2 databases are free, but they are **not** in the public
domain: the GeoLite2 End User License Agreement applies. The City
database is a paid product and is not used here.
