Installation:
-------------

LAMP
....


Install a "LAMP" server via your distribution:

* web server with php capabilities (package ``php-mysql`` provides the
  required mysqli/pdo extensions)

* sql database (mariadb)

* email server/ability to send emails (optional)


Bootstrap (Debian/Ubuntu)
.........................

Each step is a small script under ``bootstrap/`` — read it before running
it. Start with the check script (regular user); it names the exact next
step for anything that is missing:

.. code-block:: bash

   bootstrap/check.sh                            # what is missing?
   sudo bootstrap/install-mariadb_debian.sh      # mariadb server (if missing)
   sudo bootstrap/install-php_debian.sh          # php mysql extensions (if missing)
   cp bengelsystem_konfiguration.php.template bengelsystem_konfiguration.php
   $EDITOR bengelsystem_konfiguration.php        # event name, dates, LOGFILE, ...
   sudo bootstrap/create-db_debian.sh            # creates db + user, writes the
                                                 # password into the config
   bootstrap/load-schema.sh                      # schema + levels + admin
                                                 # (regular user)
   bootstrap/check.sh                            # should end with "=> ready"

``load-schema.sh`` prints the generated admin password and writes it to
``bootstrap-credentials.txt`` (gitignored). Passwords can be set
explicitly: ``DB_PASS=... sudo bootstrap/create-db_debian.sh`` and
``ADMIN_PASS=... bootstrap/load-schema.sh``. Re-running
``load-schema.sh`` is safe; ``FORCE_SCHEMA=1`` reloads the schema and
**drops all data**.

On non-Debian systems, install a web server with php (mysqli/pdo_mysql),
mariadb and create the database by hand, using the names from
``bengelsystem_konfiguration.php``:

.. code-block:: sql

   CREATE DATABASE bengelsystem CHARACTER SET utf8mb4;
   CREATE USER 'bengel'@'localhost' IDENTIFIED BY '...';
   GRANT ALL PRIVILEGES ON bengelsystem.* TO 'bengel'@'localhost';

then run ``bootstrap/load-schema.sh`` and ``bootstrap/check.sh``.

Configuration
.............

Copy the template and adapt it to your installation:

.. code-block:: bash

   cp bengelsystem_konfiguration.php.template bengelsystem_konfiguration.php

* ``MYSQL_*``: the values from the bootstrap (or your own database)
* ``LOGFILE``: a file the web server user may write, e.g. ``log/bengelsystem.log``
  (create the file, it is read by ReadLog.php)
* ``EVENTNAME``, ``INFORMATIONS_URL``, ``TAGE_DAUER``, ``$start_date``: your event
* ``URLPREFIX``: the address of the Bengelsystem installation, **without**
  trailing slash (invite links are built as ``$urlprefix/UrlLogin.php?...``)
* ``SECRET_KEY``, ``SECRET_VERIFICATION``: random values, keep them secret
* ``$dsn``: defined by the template, used by the calendar API (``html/data/``)

JS libraries
............

.. code-block:: bash

   cd html/js
   wget https://code.jquery.com/jquery-3.7.1.min.js
   cd ..
   wget https://github.com/DHTMLX/scheduler/archive/refs/tags/v6.0.5.tar.gz
   tar -xvf v6.0.5.tar.gz
   ln -s  scheduler-6.0.5 scheduler
   rm v6.0.5.tar.gz

Note: the GitHub tarball does not contain ``samples/``, so
``samples/common/controls_styles.css`` (referenced by the calendar pages)
is missing and the browser shows one harmless 404. The official dhtmlx
scheduler zip from dhtmlx.com contains it.

Login
.....

Log in with the admin account created by the bootstrap (see
``bootstrap-credentials.txt``) and change the password under
"Accountdaten". Additional admins can be created in the admin menu.
