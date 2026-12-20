"""Execute the theme's search SELECT using only in-memory CTEs, without writing records."""
from pathlib import Path
import sqlite3
import subprocess

sql = subprocess.check_output(
    ["php", str(Path(__file__).with_name("hotel-pricing.php")), "--sql"], text=True
).split("CREATE TEMPORARY TABLE temp_results AS ", 1)[1]
db = sqlite3.connect(":memory:")
db.execute("PRAGMA query_only = ON")
fixtures = """
WITH custom_posts(ID,post_status,post_type) AS (VALUES (4,'publish','hotel')),
custom_postmeta(post_id,meta_key,meta_value) AS (
    VALUES (7,'_room_hotel_id',4),(7,'_room_max_adults',2),
           (8,'_room_hotel_id',4),(8,'_room_max_adults',2)),
custom_bookings(order_id,room_type_id,rooms) AS (SELECT 1,7,1 WHERE 0),
custom_orders(id,status,date_from,date_to) AS (SELECT 1,'new',NULL,NULL WHERE 0),
custom_vacancies(room_type_id,date_from,date_to,rooms,active,promotion,price_per_room) AS
    (VALUES {values})
"""
for rates, expected in [
    ([(1, 6480), (1, 7980), (0, 9900)], 7980),
    ([(0, 6480), (0, 7980)], 7980),
    ([(1, 6500), (0, 9000)], 6500),
]:
    for order in (rates, rates[::-1]):
        rows = [(7, "2035-01-01", "2035-01-01", 5, 1, promo, price) for promo, price in order]
        rows += [(7, "2035-01-02", "2035-01-03", 5, 1, 0, 9000),
                 (8, "2035-01-01", "2035-01-03", 5, 1, 0, 9500)]
        query = fixtures.format(values=",".join(["(?,?,?,?,?,?,?)"] * len(rows))) + sql
        result = db.execute(query, [v for row in rows for v in row]).fetchall()
        assert result == [(4, 5, expected)], result
print("Hotel search OK")
