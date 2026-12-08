# Botswana location catalogue import

Upload `botswana-locations-country-state-district-city.json` from the Admin **Locations & Geography → Countries** page. The page accepts this single file and divides it into API-sized requests.

Do not use the older `botswana-locations-batch-01.json` and `botswana-locations-batch-02.json` files; they encode the former hierarchy.

The file contains 1 country, 13 state/province-layer administrative regions, 28 PHC 2022 district/urban-authority groupings, and 7,976 cities, towns, villages, and associated localities. The source catalogue has no state/province rows. The state/province layer therefore represents first-level administrative regions mapped from the PHC district groupings; it should not be read as a claim that Botswana has states. The census districts and locality names/codes are from Statistics Botswana's PHC 2022 tables, not a current legal boundary register.

Source: Statistics Botswana, [Population of Cities, Towns, Villages and Associated Localities](https://www.statsbots.org.bw/population-housing-census-2022-population-cities-towns-villages-associated-localities), PHC 2022.

The data follows `country → state_province → district → city`. Existing source refs and codes are retained for the country, 28 district groupings, and 7,976 localities. State rows are newly derived and each district grouping points to its mapped administrative region.

The import matches an existing row by level and code. When that unique code exists under an older parent, it keeps the existing location ID and updates its parent and source details. This preserves saved address and membership references while correcting the hierarchy. A same-level code that exists under multiple parents causes the import to fail for that record; resolve that ambiguity before retrying. Import is additive and does not delete unrelated records.

After upload, check the Countries, States, Districts, and Cities pages and confirm the hierarchy is active before testing address selectors.

## District / urban-authority entries

- Gaborone City
- Francistown City
- Lobatse
- Selibe Phikwe
- Orapa
- Jwaneng
- Sowa
- Ngwaketse
- Barolong
- Ngwaketse West
- South East
- Kweneng East
- Kweneng West
- Kgatleng
- Central Serowe/ Palapye
- Central Mahalapye
- Central Bobonong
- Central Boteti
- Central Tutume
- North East
- Ngamiland East
- Ngamiland West
- Chobe
- Ngamiland Delta
- Ghanzi
- Central Kgalagadi Game Reserve
- Kgalagadi South
- Kgalagadi North
