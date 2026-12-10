BARCOM · database folder
========================

Files are NUMBERED. Run them in order. If a file appears here with a number
you have not run, your database is behind your code and pages will fail with
"Base table or view not found".

FRESH INSTALL — a new, empty database
-------------------------------------
    01_structure.sql          the tables, no rows
    02_reference_data.sql     barangays, categories, keyword dictionary
    03_demo_data.sql          demo accounts and demo cases (skip for real use)

Run 01, 02, 03 in that order and STOP. Numbers 04 and above are upgrades for
an existing database; a fresh install already contains everything they add.

EXISTING DATABASE — keeping cases you already have
--------------------------------------------------
    04_upgrade_to_current.sql          stages, sheets, notes, reports tables
    05_keywords_and_multicategory_demo.sql  keyword gaps + multi-category demo
    06_staff_alerts.sql                alert types for staff notifications
    07_idl_starting_stage.sql          widens the incident log's status column
    08_repair_category_links.sql       links every case to its category row

Run every numbered file above 03 that you have not run yet, lowest first.
Each one is safe to run twice, so if you are unsure, run it — nothing is
duplicated and nothing is lost.

HOW TO RUN
----------
phpMyAdmin: select your barcom database, Import, choose the file, Go.
Command line: mysql -u root barcom < database/01_structure.sql

CHECKING
--------
    schema_check.sql          read-only; reports anything missing and names
                              the file that supplies it

WHY THE NUMBERS
---------------
Three times a code update arrived before its database change, and the first
sign was a fatal error mid-task. A numbered file you have not run is visible
in the folder listing before anything breaks.
