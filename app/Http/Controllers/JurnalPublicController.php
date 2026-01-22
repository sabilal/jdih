<?php

namespace App\Http\Controllers;

class JurnalPublicController extends BaseDokumenPublicController
{
    // Sesuaikan string ini dengan isi kolom 'tipe_dokumen' di Database Anda
    protected $tipeDokumen = 'Artikel'; 
    protected $pageTitle   = 'Daftar Jurnal & Artikel';
    protected $routeName   = 'jurnal';
}