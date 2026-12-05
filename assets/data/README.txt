zip-county.dat and counties.txt are built from the U.S. Census Bureau 2020 ZCTA-to-county
relationship file (tab20_zcta520_county20_natl.txt, public domain). Each ZIP (ZCTA) is
assigned to the county holding most of its land area. Format: one 11-byte line per ZIP,
"ZZZZZFFFFF\n" (ZIP + county FIPS), sorted for binary search. counties.txt: FIPS|name|state.
