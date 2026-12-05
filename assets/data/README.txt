zip-county.php and counties.php are built from the U.S. Census Bureau 2020 ZCTA-to-county
relationship file (tab20_zcta520_county20_natl.txt, public domain). Each ZIP (ZCTA) is
assigned to the county holding most of its land area. zip-county.php returns one string with 10
characters per ZIP ("ZZZZZFFFFF", ZIP + county FIPS), sorted for binary search. counties.php: FIPS => [name, state].
