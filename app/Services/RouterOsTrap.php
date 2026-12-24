<?php

namespace App\Services;

use RuntimeException;

/** Router menolak perintah (!trap): mis. paket tidak aktif atau user tanpa izin. Koneksi tetap bisa dipakai. */
class RouterOsTrap extends RuntimeException {}
