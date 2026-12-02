<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $villageMap = $this->ensureVillages([
            'kemuning' => ['name' => 'Kemuning', 'code' => '3313120004'],
            'dieng-kulon' => ['name' => 'Desa Dieng Kulon', 'code' => '3304090006'],
            'sembungan' => ['name' => 'Sembungan', 'code' => '3307090001'],
            'candirejo' => ['name' => 'Candirejo', 'code' => '3308100008'],
            'wanurejo' => ['name' => 'Wanurejo', 'code' => '3308100003'],
            'samiran' => ['name' => 'Samiran', 'code' => '3309050009'],
            'ponggok' => ['name' => 'Ponggok', 'code' => '3310150011'],
            'karimunjawa' => ['name' => 'Karimunjawa', 'code' => '3320130002'],
            'lerep' => ['name' => 'Lerep', 'code' => '3322130005'],
        ]);

        if (empty($villageMap)) {
            $this->command?->warn('Tidak ada village_id yang dapat dipetakan.');
            return;
        }

        $fas = ['Area parkir', 'Toilet', 'Musala', 'Warung makan', 'Pemandu lokal'];

        $tourismRows = [
            ['w1', 'kemuning', 'Kebun Teh Kemuning', 'Alam', 'kemuning', 'Hamparan kebun teh seluas ratusan hektare dengan jalur tea walk, spot foto, dan pengalaman memetik teh bersama pemetik lokal saat pagi berkabut.', 'Setiap hari, 06.00–17.00 WIB', 'Rp10.000 / orang', ['Jalur tea walk', 'Spot foto', 'Sewa ATV'], ['teh-produk', 'sayur'], true],
            ['w2', 'kemuning', 'Air Terjun Jumog', 'Alam', 'jumog', "Air terjun setinggi 30 meter yang tersembunyi di lembah hijau, dijuluki 'surga yang hilang'. Jalur 116 anak tangga membawa pengunjung ke kolam alami yang sejuk.", 'Setiap hari, 08.00–17.00 WIB', 'Rp10.000 / orang', ['Gazebo', 'Kolam anak'], ['kemuning', 'kuliner'], true],
            ['w3', 'kemuning', 'Kampung Homestay Lawu', 'Budaya', 'homestay', 'Menginap di rumah joglo warga, belajar membuat teh, dan mengikuti aktivitas harian masyarakat lereng Lawu.', 'Check-in 14.00 WIB', 'Mulai Rp250.000 / malam', ['Sarapan', 'Wi-Fi'], ['kuliner', 'kirab'], false],
            ['w4', 'dieng-kulon', 'Kompleks Candi Arjuna', 'Budaya', 'candi-arjuna', 'Gugusan candi Hindu abad ke-8 di tengah padang rumput berkabut, pusat prosesi ruwatan rambut gimbal setiap Agustus.', 'Setiap hari, 07.00–17.00 WIB', 'Rp20.000 / orang', ['Museum Kailasa', 'Sewa jaket'], ['dieng', 'kirab'], true],
            ['w5', 'dieng-kulon', 'Telaga Warna', 'Alam', 'telaga-warna', 'Telaga vulkanik yang airnya berubah warna hijau, biru, hingga kekuningan karena kandungan belerang dan pantulan cahaya.', 'Setiap hari, 07.00–16.30 WIB', 'Rp22.500 / orang', ['Menara pandang', 'Jalur trekking'], ['dieng', 'sikunir'], true],
            ['w6', 'sembungan', 'Bukit Sikunir', 'Alam', 'sikunir', 'Titik terbaik menikmati golden sunrise di atas lautan awan dengan latar Gunung Sindoro, Sumbing, Merbabu, dan Merapi.', 'Setiap hari, 03.30–10.00 WIB', 'Rp15.000 / orang', ['Area kemah', 'Sewa tenda'], ['dieng', 'telaga-warna'], true],
            ['w7', 'candirejo', 'Tur Andong Keliling Desa', 'Budaya', 'candirejo', 'Berkeliling desa dengan andong melewati kebun tumpang sari, industri rumahan slondok, dan sanggar gamelan.', 'Setiap hari, 07.00–16.00 WIB', 'Rp150.000 / andong', ['Andong', 'Welcome drink'], ['homestay', 'anyaman'], true],
            ['w8', 'candirejo', 'Watu Kendil & Sunrise Menoreh', 'Alam', 'menoreh', 'Pendakian ringan menuju batu raksasa Watu Kendil untuk melihat kabut pagi menyelimuti lembah Borobudur.', 'Setiap hari, 04.30–09.00 WIB', 'Rp25.000 / orang', ['Pemandu trekking'], ['candirejo'], false],
            ['w9', 'wanurejo', 'Balkondes & Galeri Seni Wanurejo', 'Budaya', 'batik', 'Balai ekonomi desa dengan galeri batik, sanggar tari, dan kelas kerajinan bambu bagi wisatawan.', 'Setiap hari, 09.00–20.00 WIB', 'Gratis (kelas mulai Rp50.000)', ['Kelas membatik', 'Kafe'], ['anyaman', 'menoreh'], false],
            ['w10', 'samiran', 'Bukit Sanjaya & New Selo', 'Alam', 'samiran', 'Gardu pandang dengan panorama Merapi dari jarak dekat, titik awal pendakian, dan area kemah keluarga.', 'Setiap hari, 06.00–18.00 WIB', 'Rp10.000 / orang', ['Gardu pandang', 'Area kemah'], ['sikunir', 'sayur'], true],
            ['w11', 'samiran', 'Wisata Edukasi Sapi Perah', 'Edukasi', 'sapi-perah', 'Belajar memerah susu, memberi pakan, dan mengolah susu menjadi yogurt bersama kelompok ternak Samiran.', 'Selasa–Minggu, 07.00–15.00 WIB', 'Rp35.000 / orang', ['Kelas olahan susu'], ['susu-olahan', 'samiran'], false],
            ['w12', 'ponggok', 'Umbul Ponggok', 'Alam', 'ponggok', 'Kolam mata air alami seluas 6.000 m² dengan ribuan ikan, tempat snorkeling dan foto bawah air yang ikonik.', 'Setiap hari, 07.00–17.00 WIB', 'Rp20.000 / orang', ['Sewa alat snorkeling', 'Foto bawah air', 'Loker'], ['kuliner'], true],
            ['w13', 'karimunjawa', 'Pantai Tanjung Gelam', 'Bahari', 'karimunjawa', 'Pantai pasir putih dengan pohon kelapa miring dan matahari terbenam paling terkenal di Karimunjawa.', 'Setiap hari, 24 jam', 'Rp5.000 / orang', ['Sewa kano', 'Warung seafood'], ['kuliner'], true],
            ['w14', 'lerep', 'Pasar Kuliner Jadul Lerep', 'Kuliner', 'lerep', 'Pasar tradisional tepi sungai yang buka tiap Minggu Pon; pengunjung bertransaksi dengan kepeng kayu dan menikmati jajanan tempo dulu.', 'Minggu Pon, 06.00–11.00 WIB', 'Gratis (tukar kepeng mulai Rp3.000)', ['Panggung seni', 'Area lesehan'], ['kuliner', 'kirab'], false],
        ];

        $this->runSafely('tourism_destinations', fn () => $this->seedTourismDestinations($tourismRows, $villageMap, $fas));

        $umkmRows = [
            ['u1', 'kemuning', 'Teh Kemuning Asri', 'Minuman', 'teh-produk', 'Bambang Sutrisno', 2014, 'Rumah produksi teh artisan dari pucuk pilihan kebun Kemuning: teh hijau, teh hitam ortodoks, dan teh oolong.'],
            ['u2', 'kemuning', 'Dapur Mbok Yem', 'Kuliner', 'kuliner', 'Ngatiyem', 2009, 'Warung makan khas lereng Lawu dengan sate kelinci, nasi jagung, dan wedang jahe gula aren.'],
            ['u3', 'kemuning', 'Kopi Lawu Ngargoyoso', 'Minuman', 'kopi', 'Yoga Pratama', 2019, 'Kopi arabika lereng Lawu yang diproses natural dan honey oleh kelompok tani muda.'],
            ['u4', 'dieng-kulon', 'Carica Gemilang Dieng', 'Makanan Olahan', 'carica', 'Siti Khotimah', 2011, 'Produsen manisan carica dan keripik kentang khas Dieng dengan izin PIRT.'],
            ['u5', 'dieng-kulon', 'Purwaceng Mbah Karto', 'Minuman', 'kopi', 'Kartono', 2006, 'Minuman herbal purwaceng dan kopi Dieng yang diracik secara tradisional.'],
            ['u6', 'candirejo', 'Anyaman Pandan Menoreh', 'Kerajinan', 'anyaman', 'Sri Lestari', 2012, 'Kelompok perajin perempuan yang membuat tas, tikar, dan keranjang dari pandan dan bambu.'],
            ['u7', 'candirejo', 'Slondok Bu Marni', 'Makanan Olahan', 'kuliner', 'Marni', 2001, 'Kerupuk singkong renyah khas Magelang yang diproduksi rumahan.'],
            ['u8', 'wanurejo', 'Batik Tulis Wanurejo', 'Kerajinan', 'batik', 'Nuryanto', 2008, 'Sanggar batik tulis dengan motif relief Borobudur dan pewarna alam.'],
            ['u9', 'samiran', 'Susu Segar Merbabu', 'Makanan Olahan', 'susu-olahan', 'Koperasi Tani Ternak Samiran', 2010, 'Olahan susu sapi segar: yogurt, keju mozarella, dan permen susu.'],
            ['u10', 'samiran', 'Sayur Sehat Selo', 'Pertanian', 'sayur', 'Paryanto', 2016, 'Pemasok sayur dataran tinggi: wortel, kubis, brokoli, dan daun bawang langsung dari petani.'],
            ['u11', 'ponggok', 'Nila Crispy Tirta', 'Kuliner', 'kuliner', 'BUMDes Tirta Mandiri', 2015, 'Olahan ikan nila hasil budidaya warga: nila crispy, abon, dan keripik kulit ikan.'],
            ['u12', 'karimunjawa', 'Oleh-oleh Bahari Karimun', 'Makanan Olahan', 'kuliner', 'Hj. Rohmah', 2013, 'Kerupuk ikan tenggiri, terasi, dan ikan asin kemasan hasil tangkapan nelayan.'],
            ['u13', 'lerep', 'Kopi Sirap Ungaran', 'Minuman', 'kopi', 'Hadi Santoso', 2017, 'Kopi robusta dan arabika lereng Ungaran dari kebun rakyat Lerep.'],
            ['u14', 'sembungan', 'Kentang Sikunir', 'Pertanian', 'sayur', 'Kelompok Tani Cebong', 2015, 'Kentang granola Dieng dan keripik kentang aneka rasa.'],
        ];

        $umkmIdMap = [];
        $this->runSafely('umkms', function () use ($umkmRows, $villageMap, &$umkmIdMap) {
            $umkmIdMap = $this->seedUmkms($umkmRows, $villageMap);
        });

        $productRows = [
            ['p1', 'u1', 'Teh Hijau Kemuning 100 g', 'Teh', 35000, 120, 842, 'teh-produk', 'Pucuk teh hijau petikan pagi, aroma segar dengan rasa manis ringan.'],
            ['p2', 'u1', 'Teh Hitam Ortodoks 100 g', 'Teh', 30000, 80, 615, 'teh-produk', 'Teh hitam digulung tangan dengan seduhan pekat berwarna tembaga.'],
            ['p3', 'u1', 'Teh Oolong Lawu 50 g', 'Teh', 55000, 40, 231, 'teh-produk', 'Oksidasi sedang, aroma bunga, cocok diseduh berulang.'],
            ['p4', 'u1', 'Paket Hampers Teh', 'Paket', 150000, 25, 97, 'teh-produk', 'Tiga varian teh dalam kemasan besek bambu, cocok untuk oleh-oleh.'],
            ['p5', 'u2', 'Sate Kelinci (10 tusuk)', 'Makanan', 30000, 60, 1520, 'kuliner', 'Sate kelinci bumbu kacang khas lereng Lawu.'],
            ['p6', 'u2', 'Nasi Jagung Komplet', 'Makanan', 18000, 50, 980, 'kuliner', 'Nasi jagung dengan sayur lodeh, tempe bacem, dan ikan asin.'],
            ['p7', 'u3', 'Arabika Lawu Natural 200 g', 'Kopi', 85000, 45, 310, 'kopi', 'Catatan rasa buah merah dan gula aren, sangrai medium.'],
            ['p8', 'u3', 'Kopi Tubruk Sachet (10 pcs)', 'Kopi', 40000, 100, 420, 'kopi', 'Kopi bubuk siap seduh untuk perjalanan.'],
            ['p9', 'u4', 'Manisan Carica 250 ml', 'Manisan', 12000, 300, 4210, 'carica', 'Buah carica dalam sirup, segar disajikan dingin.'],
            ['p10', 'u4', 'Carica Isi 6 Botol', 'Manisan', 65000, 90, 1280, 'carica', 'Paket oleh-oleh carica dalam dus.'],
            ['p11', 'u4', 'Keripik Kentang Dieng 200 g', 'Camilan', 25000, 150, 890, 'sayur', 'Keripik kentang granola, tersedia rasa original dan balado.'],
            ['p12', 'u5', 'Purwaceng Kopi 10 Sachet', 'Herbal', 45000, 70, 540, 'kopi', 'Perpaduan kopi dan herbal purwaceng khas Dieng.'],
            ['p13', 'u6', 'Tas Anyaman Pandan', 'Kerajinan', 120000, 30, 265, 'anyaman', 'Tas tangan anyaman pandan dengan lapisan kain lurik.'],
            ['p14', 'u6', 'Keranjang Bambu Set 3', 'Kerajinan', 95000, 20, 144, 'anyaman', 'Keranjang serbaguna tiga ukuran.'],
            ['p15', 'u7', 'Slondok Original 250 g', 'Camilan', 15000, 200, 2300, 'kuliner', 'Kerupuk singkong renyah gurih.'],
            ['p16', 'u8', 'Kain Batik Tulis Motif Relief', 'Batik', 650000, 12, 58, 'batik', 'Batik tulis katun primisima 2 meter, pewarna alam.'],
            ['p17', 'u8', 'Selendang Batik Cap', 'Batik', 120000, 40, 190, 'batik', 'Selendang batik cap motif stupa.'],
            ['p18', 'u9', 'Yogurt Merbabu 250 ml', 'Olahan Susu', 12000, 150, 3100, 'susu-olahan', 'Yogurt susu segar tanpa pengawet, aneka rasa buah.'],
            ['p19', 'u9', 'Keju Mozarella 250 g', 'Olahan Susu', 48000, 35, 410, 'susu-olahan', 'Keju mozarella dari susu sapi Samiran.'],
            ['p20', 'u9', 'Permen Susu 200 g', 'Olahan Susu', 20000, 90, 760, 'susu-olahan', 'Permen karamel susu legit.'],
            ['p21', 'u10', 'Paket Sayur Segar 5 kg', 'Sayur', 60000, 40, 520, 'sayur', 'Wortel, kubis, brokoli, dan daun bawang panen pagi.'],
            ['p22', 'u11', 'Nila Crispy 250 g', 'Olahan Ikan', 35000, 80, 1340, 'kuliner', 'Fillet nila goreng renyah siap santap.'],
            ['p23', 'u11', 'Abon Nila 100 g', 'Olahan Ikan', 28000, 60, 610, 'kuliner', 'Abon ikan nila gurih manis.'],
            ['p24', 'u12', 'Kerupuk Tenggiri 500 g', 'Olahan Ikan', 45000, 100, 870, 'kuliner', 'Kerupuk ikan tenggiri mentah siap goreng.'],
            ['p25', 'u13', 'Robusta Ungaran 200 g', 'Kopi', 55000, 60, 350, 'kopi', 'Robusta fine dengan rasa cokelat dan rempah.'],
            ['p26', 'u14', 'Kentang Granola 5 kg', 'Sayur', 75000, 50, 430, 'sayur', 'Kentang segar Dieng ukuran AB.'],
        ];

        $this->runSafely('products', fn () => $this->seedProducts($productRows, $umkmIdMap));

        $potentialRows = [
            ['pt1', 'kemuning', 'Perkebunan Teh Rakyat', 'Perkebunan', 'kemuning', 'Dukuh Kemuning & Badan', 'Sekitar 430 hektare kebun teh yang dikelola perusahaan dan petani plasma menjadi lanskap utama desa.', 'Produktivitas 1,8 ton pucuk kering/ha/tahun; sebagian tanaman berumur lebih dari 40 tahun.', 'Pengolahan teh artisan bernilai tinggi dan wisata edukasi teh sepanjang tahun.', 'Peremajaan tanaman, mesin pengolahan skala kecil, dan pelatihan cupping.'],
            ['pt2', 'kemuning', 'Hortikultura Dataran Tinggi', 'Pertanian', 'sayur', 'Dukuh Tanen', 'Wortel, kubis, dan daun bawang ditanam bergilir oleh 210 keluarga tani.', 'Panen 3 kali setahun dengan pemasaran melalui tengkulak.', 'Rantai pasok langsung ke hotel dan restoran Solo Raya.', 'Gudang pendingin dan pendampingan sertifikasi Prima 3.'],
            ['pt3', 'kemuning', 'Tradisi Dukutan & Kirab Tumpeng', 'Budaya dan Tradisi', 'kirab', 'Seluruh dukuh', 'Upacara bersih desa tahunan dengan kirab hasil bumi dan kesenian reog.', 'Diselenggarakan swadaya warga setiap tahun.', 'Agenda wisata budaya tahunan berskala kabupaten.', 'Dokumentasi, promosi digital, dan dukungan sponsor.'],
            ['pt4', 'kemuning', 'Mata Air Lereng Lawu', 'Sumber Daya Alam', 'jumog', 'Hutan desa sisi timur', 'Tujuh mata air yang memasok air bersih dan irigasi tiga desa.', 'Debit stabil, dikelola kelompok pengguna air.', 'Air minum desa dalam kemasan melalui BUMDes.', 'Kajian kelayakan dan izin pengusahaan.'],
            ['pt5', 'kemuning', 'Pemandu & Barista Muda', 'Sumber Daya Manusia', 'kopi', 'Karang Taruna', '45 pemuda terlatih sebagai pemandu wisata, barista, dan pengelola homestay.', 'Aktif melalui Pokdarwis dan Karang Taruna.', 'Layanan wisata profesional bersertifikat.', 'Sertifikasi kompetensi dan kelas bahasa asing.'],
            ['pt6', 'dieng-kulon', 'Kentang Granola Dieng', 'Pertanian', 'sayur', 'Lahan terasering Dieng Kulon', 'Komoditas utama petani Dieng dengan kualitas umbi yang dikenal nasional.', 'Produktivitas 18 ton/ha, tantangan erosi lahan.', 'Pertanian konservasi dan pengolahan keripik.', 'Bibit bersertifikat dan teknologi konservasi tanah.'],
            ['pt7', 'dieng-kulon', 'Ruwatan Rambut Gimbal', 'Budaya dan Tradisi', 'candi-arjuna', 'Kompleks Candi Arjuna', 'Tradisi pemotongan rambut gimbal anak Dieng yang menjadi inti Dieng Culture Festival.', 'Rutin digelar tiap Agustus dan menarik puluhan ribu pengunjung.', 'Wisata budaya berkelanjutan dengan kuota pengunjung.', 'Manajemen event dan pengelolaan sampah.'],
            ['pt8', 'candirejo', 'Pertanian Tumpang Sari', 'Pertanian', 'candirejo', 'Dusun Sangen', 'Pepaya, cabai, singkong, dan rambutan ditanam bersama dalam satu lahan.', 'Dikelola 180 keluarga tani.', 'Paket wisata petik buah dan kelas memasak.', 'Pendampingan agrowisata.'],
            ['pt9', 'candirejo', 'Koperasi Desa Wisata', 'Ekonomi Lokal', 'homestay', 'Sekretariat Desa Wisata', 'Koperasi yang mengelola 22 homestay, andong, dan pemandu dengan sistem bagi hasil.', 'Omzet stabil dengan anggota 120 warga.', 'Platform pemesanan daring terpadu.', 'Sistem reservasi digital.'],
            ['pt10', 'samiran', 'Peternakan Sapi Perah', 'Peternakan', 'sapi-perah', 'Dukuh Samiran & Pojok', 'Lebih dari 900 ekor sapi perah menghasilkan sekitar 7.000 liter susu per hari.', 'Susu disetor ke koperasi; nilai tambah masih rendah.', 'Unit pengolahan susu pasteurisasi dan keju.', 'Cooling unit, mesin pasteurisasi, dan pelatihan.'],
            ['pt11', 'samiran', 'Sayur Organik Lereng Merbabu', 'Pertanian', 'sayur', 'Dukuh Ngaglik', 'Lahan vulkanik subur untuk brokoli, wortel, dan tembakau.', '40 ha mulai beralih ke organik.', 'Merek sayur organik Selo.', 'Sertifikasi organik dan green house.'],
            ['pt12', 'ponggok', 'Budidaya Ikan Nila', 'Perikanan', 'ponggok', 'Kolam air deras Ponggok', 'Kolam air deras memanfaatkan aliran umbul untuk budidaya nila merah.', 'Produksi 1,2 ton per minggu.', 'Pengolahan fillet beku dan ekspor.', 'Cold storage dan sertifikasi CBIB.'],
            ['pt13', 'karimunjawa', 'Perikanan Tangkap & Rumput Laut', 'Perikanan', 'karimunjawa', 'Pesisir Karimunjawa', 'Nelayan tradisional dan budidaya rumput laut menjadi mata pencaharian utama.', 'Bergantung musim; nilai tambah rendah.', 'Pengolahan hasil laut dan ekowisata bahari.', 'Pabrik es mini dan pelatihan olahan.'],
            ['pt14', 'lerep', 'Kuliner Tradisional', 'Budaya dan Tradisi', 'kuliner', 'Pasar Jadul Lerep', 'Puluhan resep jajanan tempo dulu yang dijaga para ibu PKK.', 'Dijual rutin di Pasar Jadul.', 'Kelas memasak dan katering wisata.', 'Dapur produksi bersama.'],
            ['pt15', 'sembungan', 'Telaga Cebong', 'Sumber Daya Alam', 'telaga-warna', 'Telaga Cebong', 'Telaga alami sumber irigasi kentang sekaligus area kemah.', 'Mengalami pendangkalan.', 'Ekowisata telaga dan konservasi.', 'Normalisasi telaga dan penataan area kemah.'],
            ['pt16', 'wanurejo', 'Sentra Batik & Kerajinan', 'Ekonomi Lokal', 'batik', 'Dusun Tingal', 'Lebih dari 60 perajin batik, bambu, dan gerabah.', 'Pemasaran masih bergantung wisatawan Borobudur.', 'Etalase daring dan ekspor kerajinan.', 'Pelatihan desain dan pemasaran digital.'],
        ];

        $this->runSafely('village_potentials', fn () => $this->seedVillagePotentials($potentialRows, $villageMap));

        $opportunityRows = [
            ['o1', 'kemuning', 'Rumah Produksi Teh Artisan Kemuning', 'Agroindustri', 'Bagi Hasil', 'teh-produk', 'Rp850 juta', 'Pembangunan rumah produksi teh artisan skala kecil yang dikelola BUMDes bersama kelompok tani untuk memproduksi teh premium.', 'Terbuka'],
            ['o2', 'kemuning', 'Pengembangan Glamping Kebun Teh', 'Pariwisata', 'Kerja Sama Operasional', 'kemuning', 'Rp1,2 miliar', 'Penataan 1,5 hektare lahan desa menjadi area glamping ramah lingkungan dengan 12 tenda dan restoran.', 'Terbuka'],
            ['o3', 'kemuning', 'Gudang Pendingin Hortikultura', 'Pertanian', 'Hibah & Pendampingan', 'sayur', 'Rp400 juta', 'Fasilitas penyimpanan dingin untuk memperpanjang umur simpan sayur petani.', 'Dalam Proses'],
            ['o4', 'dieng-kulon', 'Pengolahan Carica Terpadu', 'Agroindustri', 'Bagi Hasil', 'carica', 'Rp600 juta', 'Sentra pengolahan carica higienis berstandar BPOM untuk 30 UMKM.', 'Terbuka'],
            ['o5', 'dieng-kulon', 'Homestay Hemat Energi Dieng', 'Pariwisata', 'CSR', 'dieng', 'Rp350 juta', 'Program pemasangan pemanas air tenaga surya untuk 40 homestay warga.', 'Terbuka'],
            ['o6', 'candirejo', 'Platform Reservasi Desa Wisata', 'Teknologi', 'Kemitraan Teknologi', 'candirejo', 'Rp250 juta', 'Sistem pemesanan daring paket wisata, homestay, dan andong milik koperasi.', 'Terbuka'],
            ['o7', 'samiran', 'Unit Pasteurisasi Susu Samiran', 'Agroindustri', 'Bagi Hasil', 'susu-olahan', 'Rp950 juta', 'Unit pengolahan susu pasteurisasi dan keju berkapasitas 3.000 liter per hari.', 'Terbuka'],
            ['o8', 'ponggok', 'Cold Storage Fillet Nila', 'Perikanan', 'Kerja Sama Operasional', 'ponggok', 'Rp700 juta', 'Fasilitas pembekuan dan pengemasan fillet nila untuk pasar ritel modern.', 'Terbuka'],
            ['o9', 'karimunjawa', 'Ekowisata Mangrove & Edukasi Bahari', 'Pariwisata', 'Kerja Sama Operasional', 'karimunjawa', 'Rp500 juta', 'Jalur trekking mangrove, pusat informasi, dan paket edukasi konservasi.', 'Terbuka'],
            ['o10', 'wanurejo', 'Etalase Digital Kerajinan Borobudur', 'Ekonomi Kreatif', 'Kemitraan Teknologi', 'batik', 'Rp180 juta', 'Toko daring bersama dan studio foto produk untuk perajin Wanurejo.', 'Terbuka'],
            ['o11', 'lerep', 'Dapur Produksi Kuliner Jadul', 'Ekonomi Kreatif', 'CSR', 'kuliner', 'Rp220 juta', 'Dapur bersama berstandar keamanan pangan untuk kelompok PKK.', 'Ditutup'],
        ];

        $this->runSafely('investment_opportunities', fn () => $this->seedInvestmentOpportunities($opportunityRows, $villageMap));

        $newsRows = [
            ['n1', 'kemuning', 'Panen Raya Teh Kemuning Dibuka dengan Kirab Tumpeng', 'Kegiatan Desa', 'kirab', '2026-11-18', 'Tim Media Desa Kemuning', 'Ratusan warga mengarak tumpeng hasil bumi menandai dimulainya musim petik teh akhir tahun.', true],
            ['n2', 'kemuning', 'Pelatihan Barista untuk 30 Pemuda Karang Taruna', 'Pengembangan', 'kopi', '2026-11-10', 'Dwi Astuti', 'Pelatihan tiga hari membekali pemuda desa dengan keterampilan seduh manual dan pengelolaan kedai.', false],
            ['n3', 'kemuning', 'Jalur Tea Walk Baru Sepanjang 2,4 Km Resmi Dibuka', 'Wisata', 'kemuning', '2026-10-28', 'Pokdarwis Kemuning', 'Jalur baru menghubungkan kebun teh dengan Air Terjun Jumog dan dilengkapi papan interpretasi.', false],
            ['n4', 'kemuning', 'Pengumuman: Jadwal Posyandu dan Vaksinasi November', 'Pengumuman', 'musyawarah', '2026-11-02', 'Pemerintah Desa Kemuning', 'Layanan posyandu digelar di lima pos dukuh sesuai jadwal yang telah ditetapkan.', false],
            ['n5', 'dieng-kulon', 'Dieng Culture Festival Catat 42 Ribu Pengunjung', 'Budaya', 'candi-arjuna', '2026-08-25', 'Panitia DCF', 'Prosesi ruwatan rambut gimbal dan festival lampion kembali menjadi magnet wisatawan.', true],
            ['n6', 'dieng-kulon', 'Petani Dieng Mulai Terapkan Terasering Konservasi', 'Pengembangan', 'sayur', '2026-10-05', 'Kelompok Tani Perkasa', 'Sebanyak 25 hektare lahan kentang ditata ulang untuk menekan erosi.', false],
            ['n7', 'candirejo', 'Candirejo Terima Kunjungan Studi dari 12 Desa', 'Kegiatan Desa', 'candirejo', '2026-11-06', 'Koperasi Desa Wisata', 'Peserta belajar pengelolaan homestay dan sistem bagi hasil koperasi.', false],
            ['n8', 'samiran', 'Koperasi Susu Samiran Luncurkan Yogurt Rasa Lokal', 'Pengembangan', 'susu-olahan', '2026-10-19', 'Koperasi Tani Ternak', 'Varian stroberi Selo dan jahe madu melengkapi produk olahan susu desa.', true],
            ['n9', 'ponggok', 'BUMDes Ponggok Bagikan Sisa Hasil Usaha untuk Warga', 'Ekonomi', 'musyawarah', '2026-09-30', 'BUMDes Tirta Mandiri', 'Pendapatan wisata umbul kembali disalurkan untuk jaminan kesehatan dan beasiswa.', false],
            ['n10', 'karimunjawa', 'Nelayan dan Pemandu Selam Bersihkan Terumbu Karang', 'Lingkungan', 'karimunjawa', '2026-10-12', 'Pokdarwis Bahari', 'Aksi bersih laut mengangkat 310 kg sampah dari tiga titik selam.', false],
            ['n11', 'lerep', 'Pasar Jadul Lerep Hadirkan 60 Lapak Kuliner Tempo Dulu', 'Budaya', 'lerep', '2026-11-15', 'Pokdarwis Rukun Santoso', 'Pengunjung memadati pasar tepi sungai sejak pagi untuk menukar kepeng.', false],
            ['n12', 'wanurejo', 'Perajin Wanurejo Ikuti Pameran Kriya Nasional', 'Ekonomi', 'batik', '2026-11-01', 'Sanggar Batik Wanurejo', 'Batik motif relief Borobudur mendapat pesanan dari tiga kota.', false],
            ['n13', 'sembungan', 'Penataan Jalur Pendakian Sikunir Rampung', 'Wisata', 'sikunir', '2026-10-22', 'Pemdes Sembungan', 'Pagar pengaman dan anak tangga baru dipasang sepanjang 800 meter.', false],
        ];

        $this->runSafely('news', fn () => $this->seedNews($newsRows, $villageMap));

        $eventRows = [
            ['e1', 'kemuning', 'Festival Teh Kemuning', 'Budaya', '2026-12-13', 'Lapangan Kemuning', 'Pameran teh, lomba seduh, dan pentas reog.'],
            ['e2', 'kemuning', 'Musyawarah Desa RKPDes 2027', 'Pemerintahan', '2026-12-04', 'Balai Desa Kemuning', 'Penyusunan rencana kerja pemerintah desa tahun 2027.'],
            ['e3', 'kemuning', 'Kerja Bakti Jalur Jumog', 'Lingkungan', '2026-11-30', 'Air Terjun Jumog', 'Bersih jalur dan penanaman 200 bibit pohon.'],
            ['e4', 'dieng-kulon', 'Jazz Atas Awan Akhir Tahun', 'Budaya', '2026-12-27', 'Kompleks Candi Arjuna', 'Konser musik dan pelepasan lampion.'],
            ['e5', 'candirejo', 'Saparan Candirejo', 'Budaya', '2026-12-20', 'Balai Desa Candirejo', 'Kirab budaya dan pentas jathilan.'],
            ['e6', 'samiran', 'Festival Susu & Sayur Selo', 'Ekonomi', '2026-12-06', 'Lapangan Samiran', 'Bazar produk tani ternak dan lomba olahan susu.'],
        ];

        $this->runSafely('events', fn () => $this->seedEvents($eventRows, $villageMap));
    }

    private function runSafely(string $label, callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            $this->command?->warn("[{$label}] gagal: " . $e->getMessage());
        }
    }

    private function parseRupiahToFloat(string $text): float
    {
        $lower = strtolower($text);
        if (str_starts_with(trim($lower), 'gratis')) {
            return 0.0;
        }

        if (preg_match('/rp\s*([0-9.,]+)/i', $text, $m)) {
            $numStr = str_replace('.', '', $m[1]);
            $numStr = str_replace(',', '.', $numStr);
            return (float) $numStr;
        }

        return 0.0;
    }

    private function parseInvestmentValue(string $text): float
    {
        $lower = strtolower($text);
        $multiplier = 1.0;
        if (str_contains($lower, 'miliar')) {
            $multiplier = 1_000_000_000.0;
        } elseif (str_contains($lower, 'juta')) {
            $multiplier = 1_000_000.0;
        }

        if (preg_match('/([0-9]+(?:[.,][0-9]+)?)/', $text, $m)) {
            $numStr = $multiplier > 1.0
                ? str_replace(',', '.', $m[1])
                : str_replace(',', '.', str_replace('.', '', $m[1]));
            return ((float) $numStr) * $multiplier;
        }

        return 0.0;
    }

    private function columnType(string $table, string $col): string
    {
        if (!Schema::hasColumn($table, $col)) {
            return '';
        }
        return strtolower((string) Schema::getColumnType($table, $col));
    }

    private function formatPriceForColumn(string $table, string $col, string $rawText): mixed
    {
        $type = $this->columnType($table, $col);
        if (str_contains($type, 'int') || str_contains($type, 'dec') || str_contains($type, 'float') || str_contains($type, 'double')) {
            return $this->parseRupiahToFloat($rawText);
        }
        return $rawText;
    }

    private function mapPotentialCategory(string $rawCategory): string
    {
        return match ($rawCategory) {
            'Pertanian' => 'agriculture',
            'Perkebunan' => 'plantation',
            'Perikanan' => 'fishery',
            'Peternakan' => 'livestock',
            'Sumber Daya Alam' => 'natural_resources',
            'Kerajinan' => 'local_craft',
            'Budaya dan Tradisi' => 'culture_tradition',
            'Sumber Daya Manusia' => 'human_resources',
            'Edukasi' => 'education',
            'Ekonomi Lokal' => 'other_economy',
            default => 'other_economy',
        };
    }

    private function mapStatusValue(string $table, string $rawStatus): string
    {
        $colInfo = DB::selectOne("SHOW COLUMNS FROM `{$table}` LIKE 'status'");
        $type = strtolower((string) ($colInfo->Type ?? ''));
        if (str_starts_with($type, 'enum(')) {
            preg_match_all("/'([^']+)'/", $type, $matches);
            $allowed = $matches[1] ?? [];
            $mapped = match ($rawStatus) {
                'Terbuka' => in_array('open', $allowed, true) ? 'open' : ($allowed[0] ?? 'open'),
                'Dalam Proses' => in_array('in_progress', $allowed, true) ? 'in_progress' : ($allowed[1] ?? ($allowed[0] ?? 'open')),
                'Ditutup' => in_array('closed', $allowed, true) ? 'closed' : (end($allowed) ?: 'closed'),
                default => $allowed[0] ?? $rawStatus,
            };
            return $mapped;
        }
        return $rawStatus;
    }

    private function filterExistingColumns(string $table, array $payload): array
    {
        return array_filter(
            $payload,
            fn ($val, $col) => Schema::hasColumn($table, $col) && $val !== null,
            ARRAY_FILTER_USE_BOTH
        );
    }

    private function ensureVillages(array $items): array
    {
        $map = [];
        if (!Schema::hasTable('villages')) {
            return $map;
        }

        $defaultDistrictId = Schema::hasTable('districts')
            ? (DB::table('districts')->value('id') ?? 1)
            : 1;

        $existing = DB::table('villages')->get();

        foreach ($items as $slug => $meta) {
            $name = $meta['name'];
            $code = $meta['code'];

            $found = $existing->first(function ($r) use ($slug, $name, $code) {
                $rSlug = strtolower((string) ($r->slug ?? ''));
                $rName = strtolower((string) ($r->name ?? ''));
                $rCode = (string) ($r->code ?? '');
                return $rCode === $code
                    || $rSlug === strtolower($slug)
                    || $rName === strtolower($name)
                    || str_contains($rName, strtolower(str_replace('Desa ', '', $name)));
            });

            if ($found) {
                $map[$slug] = $found->id;
                continue;
            }

            $payload = $this->filterExistingColumns('villages', [
                'district_id' => $defaultDistrictId,
                'code' => $code,
                'name' => $name,
                'slug' => $slug,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $id = DB::table('villages')->insertGetId($payload);
            $map[$slug] = $id;
            $existing->push((object) array_merge($payload, ['id' => $id]));
        }

        return $map;
    }

    private function seedTourismDestinations(array $rows, array $villageMap, array $fas): void
    {
        $table = 'tourism_destinations';
        if (!Schema::hasTable($table)) {
            return;
        }

        $defaultCategoryId = Schema::hasTable('tourism_categories')
            ? DB::table('tourism_categories')->value('id')
            : null;

        foreach ($rows as [$code, $vSlug, $name, $category, $image, $description, $hours, $ticket, $extra, $gallery, $featured]) {
            $villageId = $villageMap[$vSlug] ?? null;
            if (!$villageId) {
                continue;
            }

            $slug = Str::slug($name . '-' . $code);
            $payload = $this->filterExistingColumns($table, [
                'village_id' => $villageId,
                'tourism_category_id' => $defaultCategoryId,
                'category_id' => $defaultCategoryId,
                'name' => $name,
                'slug' => $slug,
                'category' => $category,
                'image' => $image,
                'gallery' => json_encode(array_values(array_unique([$image, ...$gallery]))),
                'description' => $description,
                'opening_hours' => $hours,
                'hours' => $hours,
                'ticket_price' => $this->formatPriceForColumn($table, 'ticket_price', $ticket),
                'ticket' => $this->formatPriceForColumn($table, 'ticket', $ticket),
                'facilities' => json_encode(array_values(array_unique([...$fas, ...$extra]))),
                'is_featured' => $featured ? 1 : 0,
                'featured' => $featured ? 1 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table($table)->updateOrInsert(
                Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['name' => $name],
                $payload
            );
        }
    }

    private function seedUmkms(array $rows, array $villageMap): array
    {
        $table = 'umkms';
        $idMap = [];
        if (!Schema::hasTable($table)) {
            return $idMap;
        }

        $defaultCategoryId = Schema::hasTable('umkm_categories')
            ? DB::table('umkm_categories')->value('id')
            : null;
        $defaultUserId = Schema::hasTable('users')
            ? DB::table('users')->value('id')
            : null;

        foreach ($rows as [$code, $vSlug, $name, $category, $image, $owner, $since, $description]) {
            $villageId = $villageMap[$vSlug] ?? null;
            if (!$villageId) {
                continue;
            }

            $slug = Str::slug($name . '-' . $code);
            $payload = $this->filterExistingColumns($table, [
                'village_id' => $villageId,
                'owner_id' => $defaultUserId,
                'user_id' => $defaultUserId,
                'umkm_category_id' => $defaultCategoryId,
                'category_id' => $defaultCategoryId,
                'name' => $name,
                'slug' => $slug,
                'category' => $category,
                'image' => $image,
                'owner_name' => $owner,
                'owner' => $owner,
                'established_year' => $since,
                'since' => $since,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $lookup = Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['name' => $name];
            DB::table($table)->updateOrInsert($lookup, $payload);

            $record = DB::table($table)->where($lookup)->first();
            if ($record) {
                $idMap[$code] = $record->id;
            }
        }

        return $idMap;
    }

    private function seedProducts(array $rows, array $umkmIdMap): void
    {
        $table = 'products';
        if (!Schema::hasTable($table)) {
            return;
        }

        foreach ($rows as [$code, $uCode, $name, $category, $price, $stock, $sold, $image, $description]) {
            $umkmId = $umkmIdMap[$uCode] ?? null;
            if (!$umkmId) {
                continue;
            }

            $slug = Str::slug($name . '-' . $code);
            $payload = $this->filterExistingColumns($table, [
                'umkm_id' => $umkmId,
                'name' => $name,
                'slug' => $slug,
                'category' => $category,
                'price' => $price,
                'stock' => $stock,
                'sold_count' => $sold,
                'sold' => $sold,
                'image' => $image,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table($table)->updateOrInsert(
                Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['name' => $name],
                $payload
            );
        }
    }

    private function seedVillagePotentials(array $rows, array $villageMap): void
    {
        $table = 'village_potentials';
        if (!Schema::hasTable($table)) {
            return;
        }

        foreach ($rows as [$code, $vSlug, $title, $category, $image, $location, $description, $condition, $development, $needs]) {
            $villageId = $villageMap[$vSlug] ?? null;
            if (!$villageId) {
                continue;
            }

            $slug = Str::slug($title . '-' . $code);
            $payload = $this->filterExistingColumns($table, [
                'village_id' => $villageId,
                'title' => $title,
                'name' => $title,
                'slug' => $slug,
                'category' => $this->mapPotentialCategory($category),
                'image' => $image,
                'location' => $location,
                'description' => $description,
                'existing_condition' => $condition,
                'condition' => $condition,
                'development_plan' => $development,
                'development' => $development,
                'needs' => $needs,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table($table)->updateOrInsert(
                Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['title' => $title],
                $payload
            );
        }
    }

    private function seedInvestmentOpportunities(array $rows, array $villageMap): void
    {
        $table = 'investment_opportunities';
        if (!Schema::hasTable($table)) {
            return;
        }

        $defaultCategoryId = Schema::hasTable('investment_categories')
            ? DB::table('investment_categories')->value('id')
            : null;

        foreach ($rows as [$code, $vSlug, $title, $category, $cooperation, $image, $value, $description, $status]) {
            $villageId = $villageMap[$vSlug] ?? null;
            if (!$villageId) {
                continue;
            }

            $slug = Str::slug($title . '-' . $code);
            $parsedValue = $this->parseInvestmentValue($value);
            $valColType = $this->columnType($table, 'investment_value');
            $formattedValue = (str_contains($valColType, 'int') || str_contains($valColType, 'dec') || str_contains($valColType, 'float'))
                ? $parsedValue
                : $value;

            $payload = $this->filterExistingColumns($table, [
                'village_id' => $villageId,
                'investment_category_id' => $defaultCategoryId,
                'category_id' => $defaultCategoryId,
                'title' => $title,
                'slug' => $slug,
                'category' => $category,
                'cooperation_scheme' => $cooperation,
                'cooperation' => $cooperation,
                'image' => $image,
                'investment_value' => $formattedValue,
                'value' => $formattedValue,
                'description' => $description,
                'status' => $this->mapStatusValue($table, $status),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table($table)->updateOrInsert(
                Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['title' => $title],
                $payload
            );
        }
    }

    private function seedNews(array $rows, array $villageMap): void
    {
        $table = 'news';
        if (!Schema::hasTable($table)) {
            return;
        }

        $defaultCategoryId = Schema::hasTable('news_categories')
            ? DB::table('news_categories')->value('id')
            : null;
        $defaultUserId = Schema::hasTable('users')
            ? DB::table('users')->value('id')
            : null;

        foreach ($rows as [$code, $vSlug, $title, $category, $image, $date, $author, $excerpt, $featured]) {
            $villageId = $villageMap[$vSlug] ?? null;
            if (!$villageId) {
                continue;
            }

            $slug = Str::slug($title . '-' . $code);
            $content = implode("\n\n", [
                $excerpt,
                'Kegiatan ini melibatkan pemerintah desa, kelompok masyarakat, dan pelaku usaha setempat. Kepala desa menyampaikan bahwa partisipasi warga menjadi kunci agar manfaat program dirasakan merata hingga tingkat dukuh.',
                'Ke depan, pemerintah desa akan menindaklanjuti hasil kegiatan melalui musyawarah desa serta membuka ruang kolaborasi dengan mitra pembangunan melalui platform DESANUSA.',
            ]);

            $payload = $this->filterExistingColumns($table, [
                'village_id' => $villageId,
                'user_id' => $defaultUserId,
                'news_category_id' => $defaultCategoryId,
                'category_id' => $defaultCategoryId,
                'title' => $title,
                'slug' => $slug,
                'category' => $category,
                'image' => $image,
                'published_at' => $date,
                'date' => $date,
                'author_name' => $author,
                'author' => $author,
                'excerpt' => $excerpt,
                'content' => $content,
                'is_featured' => $featured ? 1 : 0,
                'featured' => $featured ? 1 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table($table)->updateOrInsert(
                Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['title' => $title],
                $payload
            );
        }
    }

    private function seedEvents(array $rows, array $villageMap): void
    {
        $table = 'events';
        if (!Schema::hasTable($table)) {
            return;
        }

        $defaultUserId = Schema::hasTable('users')
            ? DB::table('users')->value('id')
            : null;

        foreach ($rows as [$code, $vSlug, $title, $category, $date, $place, $description]) {
            $villageId = $villageMap[$vSlug] ?? null;
            if (!$villageId) {
                continue;
            }

            $slug = Str::slug($title . '-' . $code);
            $startAt = $date . ' 08:00:00';
            $endAt = $date . ' 17:00:00';

            $payload = $this->filterExistingColumns($table, [
                'village_id' => $villageId,
                'user_id' => $defaultUserId,
                'title' => $title,
                'slug' => $slug,
                'category' => $category,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'event_date' => $date,
                'date' => $date,
                'location' => $place,
                'place' => $place,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table($table)->updateOrInsert(
                Schema::hasColumn($table, 'slug') ? ['slug' => $slug] : ['title' => $title],
                $payload
            );
        }
    }
}