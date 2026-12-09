# DESIGN.md --- GLUCAST

## Premium Research Presentation · Riset Teknologi Informasi 2026

**Judul proyek:** GLUCAST --- GLUcose Forecasting and Clinical Alert
System\
**Landasan utama:** `C_GLUCAST_MakalahUTS.pdf`\
**Output:** PowerPoint `.pptx` editable, format 16:9\
**Prinsip:** *Few words. Clear evidence. Strong research logic.*

> **Aturan paling penting:** presentasi harus mengikuti struktur makalah
> yang sebenarnya, yaitu BAB I Teknik Studi Literatur, BAB II Analisis
> Masalah, dan BAB III Perumusan Masalah Penelitian. Jangan mengubahnya
> menjadi presentasi umum tentang pengembangan aplikasi atau laporan
> eksperimen model.

------------------------------------------------------------------------

## 1. Creative Direction

### Konsep

**"From literature to a well-defined research problem."**

Bangun presentasi dengan nuansa **premium scientific editorial**:
gabungan keynote teknologi kesehatan, visualisasi data klinis, dan
presentasi akademik yang terkurasi. Hasilnya harus terlihat modern,
presisi, meyakinkan, dan tidak seperti template AI generik.

### Narasi utama

**Literatur → bukti masalah → analisis akar masalah → research gap →
perumusan masalah → GLUCAST sebagai solusi yang diusulkan**

GLUCAST merupakan gagasan/sistem yang diusulkan dalam makalah. Bedakan
dengan jelas: - **Hasil kajian literatur** - **Temuan analisis dataset
yang dilaporkan makalah** - **Analisis dan rumusan masalah** - **Solusi
atau rancangan yang diusulkan** - **Dampak yang diharapkan, bukan hasil
klinis yang sudah terbukti**

### Karakter visual

-   Clinical clarity: grafik dan diagram harus terbaca.
-   Research-first: metode studi literatur dan analisis masalah tidak
    boleh sekadar menjadi pengantar.
-   Human-centered AI: AI mendukung keputusan tenaga kesehatan, bukan
    menggantikannya.
-   Premium editorial: ruang kosong, headline singkat, komposisi
    asimetris yang terukur.
-   Controlled urgency: warna coral hanya untuk risiko dan sorotan
    penting.

### Hindari

-   Paragraf panjang yang disalin dari makalah.
-   Menghilangkan BAB I atau menjadikan semua slide berfokus pada model
    LSTM.
-   Mengubah urutan atau nama tiga bab.
-   Klaim bahwa GLUCAST telah tervalidasi klinis jika makalah tidak
    menyatakan demikian.
-   Nilai metrik, ranking SHAP, angka kasus, atau sitasi yang tidak
    tersedia di makalah.
-   Template medis generik, robot AI, otak neon, glow, glassmorphism
    berat, dan ikon dekoratif berlebihan.

------------------------------------------------------------------------

## 2. Canvas & Layout System

-   **Aspect ratio:** 16:9 widescreen, 13.333 × 7.5 inci.
-   **Safe margin:** sekitar 5% pada semua sisi.
-   **Grid:** 12 kolom konseptual dengan alignment konsisten.
-   **Whitespace:** sisakan ruang; jangan memenuhi setiap sudut.
-   **Satu pesan utama per slide.**
-   **Maksimal 3--5 kelompok informasi per slide.**
-   Gunakan frasa pendek, angka utama, label, diagram, dan grafik.
-   Footer sederhana: `GLUCAST · RTI 2026` + nomor slide.
-   Beri penanda bab yang konsisten, misalnya
    `BAB I / LITERATURE REVIEW`, tanpa mengganti nama bab asli dalam
    bahasa Indonesia.

### Tipografi

Maksimal dua keluarga font: - **Headline:** Manrope, Inter Display, atau
Aptos Display. - **Body/data:** Inter, Aptos, atau Source Sans 3.

Ukuran rekomendasi: - Cover: 36--48 pt. - Judul slide: 28--34 pt. -
Subjudul: 20--24 pt. - Isi: 18--22 pt. - Label grafik: 14--18 pt. -
Sumber/catatan: 11--13 pt, selama masih terbaca saat diproyeksikan.

Gunakan sentence case. Hindari terlalu banyak jenis bobot font dalam
satu slide.

------------------------------------------------------------------------

## 3. Color System

Palet klinis terang, elegan, dan berkontras tinggi.

  Token            HEX         Penggunaan
  ---------------- ----------- ---------------------------------
  Clinical White   `#F8FAFC`   Latar utama
  Pure White       `#FFFFFF`   Area konten dan panel
  Deep Ink         `#17212B`   Headline dan teks utama
  Slate            `#526170`   Teks sekunder
  Cool Gray        `#DCE3E8`   Garis, grid, divider
  Clinical Teal    `#167D8D`   Alur sistem, teknologi, solusi
  Soft Teal        `#DDF1F1`   Panel pendukung
  Signal Coral     `#D95757`   Risiko, masalah kritis, sorotan
  Soft Coral       `#FBE8E6`   Latar risiko
  Amber            `#D99A28`   Status waspada
  Soft Amber       `#FFF2D7`   Latar status waspada
  Safe Green       `#2E8066`   Status normal, jika relevan

Aturan: - Gunakan putih/ivory sebagai latar mayoritas. - Coral bukan
warna dekorasi umum; gunakan hanya untuk risiko atau satu insight
penting. - Status Normal/Waspada/Kritis harus memiliki label teks, bukan
warna saja. - Grafik harus tetap dapat dipahami tanpa mengandalkan
warna.

------------------------------------------------------------------------

## 4. Visual Language

### Motif utama

-   Garis kurva glukosa sebagai motif berulang yang halus.
-   Zona target glukosa **70--180 mg/dL**, bila konteks grafik sesuai
    dengan makalah.
-   Timeline prediksi **30 menit ke depan**.
-   Alur
    `Literatur → Masalah → Research Gap → Rumusan Masalah → Usulan GLUCAST`.
-   Diagram pohon masalah.
-   Diagram pipeline data → preprocessing → LSTM → SHAP → dashboard,
    sebagai gambaran solusi yang diusulkan.

### Aturan aset

-   Prioritaskan tabel, diagram, dan grafik yang dapat diturunkan dari
    makalah.
-   Literature matrix harus disintesis menjadi insight visual; jangan
    menempelkan tabel panjang berukuran kecil.
-   Mockup dashboard harus diberi label **"Ilustrasi
    rancangan/purwarupa"** jika bukan tangkapan layar sistem nyata.
-   Jangan membuat grafik seolah-olah merupakan hasil eksperimen baru.
-   Jika angka atau detail tidak tersedia, hilangkan atau tandai
    `perlu verifikasi`; jangan mengarang.

------------------------------------------------------------------------

## 5. Content Rules --- Slide Harus Berupa Poin Penting

-   Bahasa utama: Bahasa Indonesia.
-   Pertahankan istilah asli dalam makalah: *Teknik Studi Literatur,
    Analisis Masalah, Perumusan Masalah Penelitian, research gap, LSTM,
    SHAP, OhioT1DM, RMSE*.
-   Judul slide sebaiknya berupa insight atau pertanyaan yang tajam.
-   Maksimal 3--5 poin utama; satu poin idealnya satu baris pendek.
-   Detail penjelasan disampaikan lisan atau melalui presenter notes.
-   Cantumkan sumber ringkas di slide yang menggunakan angka atau temuan
    literatur.
-   Gunakan hanya nama penulis, tahun, data, dan klaim yang terdapat
    dalam makalah.
-   Jangan menambahkan bab baru yang mengubah struktur akademik makalah.
-   Teknologi GLUCAST menjadi bagian solusi dan perumusan masalah, bukan
    alasan untuk menghapus pembahasan teknik studi literatur.

------------------------------------------------------------------------

## 6. Storyboard Wajib --- Mengikuti Tiga Bab Makalah

Buat **9 slide utama** berikut. Urutan ini sengaja disusun untuk
mempertahankan struktur makalah sekaligus membuat presentasi mengalir.
Jika dosen memberikan batas jumlah slide khusus, ringkas layout tanpa
menghilangkan isi wajib dari ketiga bab.

### SLIDE 1 --- COVER

**Headline:** `GLUCAST`\
**Subheadline:**
`Dari studi literatur menuju peringatan dini risiko glikemik`

Poin: - GLUcose Forecasting and Clinical Alert System. - Mata kuliah:
Riset Teknologi Informasi. - Nama anggota, NIM, dosen, program studi,
dan universitas **salin persis dari halaman sampul makalah**.

Visual: - Kurva glukosa minimalis sebagai hero visual. - Satu titik
prediksi yang ditandai. - Headline dominan, komposisi editorial
asimetris. - Jangan menambahkan identitas yang tidak terdapat dalam
makalah.

------------------------------------------------------------------------

### SLIDE 2 --- BAB I: TEKNIK STUDI LITERATUR

**Headline:** `10 artikel untuk memetakan fondasi GLUCAST`

Poin: - **Jumlah:** 10 artikel ilmiah. - **Rentang publikasi:**
2022--2026. - Fokus: prediksi kadar glukosa darah. - Fokus: deteksi
risiko hipoglikemia dan hiperglikemia. - Fokus: LSTM dan Explainable
AI/SHAP.

Visual: - Angka `10` sebagai visual utama. - Rentang tahun sebagai
timeline. - Empat kelompok tema ditampilkan sebagai label atau kelompok
editorial. - Beri penanda `BAB I · A–B`.

Jangan: - Mengganti jumlah artikel atau rentang tahun. - Menyatakan
semua artikel menggunakan LSTM/SHAP jika tidak demikian dalam makalah.

------------------------------------------------------------------------

### SLIDE 3 --- BAB I: SUMBER, KATA KUNCI, DAN LITERATURE MATRIX

**Headline:** `Literatur bukan sekadar dikumpulkan—tetapi dibandingkan`

Poin: - Kata kunci pencarian yang tercantum di makalah. - Sumber
penelitian literatur yang benar-benar tercantum di makalah. - Sintesis
*literature matrix*: pendekatan, hasil/temuan, keterbatasan, dan
relevansi bagi GLUCAST. - Insight utama yang menghubungkan studi
terdahulu dengan kebutuhan penelitian.

Visual: - Tampilkan alur pencarian dan pengelompokan literatur secara
ringkas. - Pilih 3--4 insight sintesis yang mewakili isi matrix; jangan
membuat kesimpulan baru yang tidak didukung. - Gunakan format
`Temuan literatur → Keterbatasan → Peluang penelitian`. - Tampilkan
sitasi singkat pada insight terkait.

**Penting:** Nama database, platform, atau kata kunci harus diambil dari
makalah. Jangan mengarang sumber pencarian. Jika daftar kata kunci
terlalu panjang, kelompokkan tanpa mengubah maknanya.

------------------------------------------------------------------------

### SLIDE 4 --- BAB II: ANALISIS MASALAH

**Headline:**
`Masalahnya bukan hanya kadar glukosa—tetapi keterlambatan mengenali risikonya`

Poin: - Gejala: fluktuasi glukosa yang dinamis dan berbeda
antarpasien. - Masalah inti: anomali glikemik berisiko tidak terdeteksi
sejak dini. - Penyebab: data kompleks/nonlinier/noisy, efek tunda
makanan dan insulin, keterbatasan pemantauan reaktif, serta keterbatasan
interpretabilitas model. - Solusi yang diusulkan: prediksi LSTM +
penjelasan SHAP + dashboard peringatan.

Visual: - Diagram `GEJALA → MASALAH INTI → PENYEBAB → SOLUSI`. - Satu
kalimat masalah inti dibuat paling dominan. - Label `BAB II · A–B`. -
Jangan menyamakan gejala, akar penyebab, dan dampak.

------------------------------------------------------------------------

### SLIDE 5 --- BAB II: SUMBER MASALAH, 5W+1H, DAN POHON MASALAH

**Headline:**
`Akar masalah berada di antara kompleksitas data dan respons yang terlambat`

Poin: - Sumber masalah sebagaimana dikelompokkan dalam makalah:
data/laporan kesehatan, praktik klinis, kebijakan, literatur/metodologi,
dan analisis eksplorasi dataset. - Ringkasan 5W+1H: What, Why, Who,
Where, When, How---gunakan jawaban sesuai isi makalah. - Pohon masalah:
penyebab di bawah, masalah inti di tengah, dampak di atas.

Visual: - Pohon masalah menjadi visual utama, bukan tabel paragraf. -
Gunakan 5W+1H sebagai strip pertanyaan singkat di sisi atau bawah
slide. - Cantumkan sumber pada angka atau temuan yang ditampilkan. -
Jika seluruh jawaban 5W+1H terlalu banyak, tampilkan kata kunci di slide
dan letakkan penjelasan tambahan pada presenter notes.

**Akurasi:** pertahankan struktur sebab--masalah--akibat dari makalah.
Jangan mengganti atau menambah akar penyebab hanya demi memenuhi layout.

------------------------------------------------------------------------

### SLIDE 6 --- BAB III: JENIS RESEARCH GAP

**Headline:**
`Prediksi yang akurat belum otomatis menjadi sistem yang dapat dipercaya`

Tiga research gap yang tercantum di makalah:

1.  **Methodological Gap**
    -   Model statistik klasik terbatas untuk pola glukosa yang
        dinamis/nonlinier.
    -   LSTM menawarkan pendekatan temporal, tetapi memiliki tantangan
        interpretabilitas.
2.  **Explainability & Clinical Trust Gap**
    -   Prediksi perlu disertai alasan yang dapat dipahami.
    -   Kebutuhan integrasi XAI/SHAP dengan prediksi glukosa.
3.  **Practical Implementation Gap**
    -   Pemantauan reaktif belum memberikan prediksi risiko lebih awal.
    -   Kebutuhan integrasi prediksi dan penjelasan dalam
        dashboard/peringatan.

Visual: - Tiga kolom editorial dengan satu kalimat ringkas per gap. -
Tampilkan hubungan antargap: `Predict → Explain → Act`. - Sertakan
sitasi dari literatur di makalah. - Hindari klaim absolut tentang semua
dokter atau semua sistem klinis.

------------------------------------------------------------------------

### SLIDE 7 --- BAB III: KASUS LOKAL DAN TRANSFORMASI PERMASALAHAN

**Headline:**
`Dari kondisi lokal menuju pertanyaan penelitian yang terarah`

Poin: - Kasus lokal yang diangkat: gunakan konteks, sumber, dan istilah
persis dari makalah. - Transformasi: kondisi/fakta → masalah spesifik →
penyebab → kebutuhan solusi → rumusan masalah. - Hubungkan konteks
Indonesia dengan kebutuhan pemantauan glukosa yang lebih preventif hanya
sejauh didukung sumber dalam makalah.

Visual: - Alur transformasi dari kiri ke kanan. - Tampilkan satu fakta
lokal paling relevan dengan sumber dan tahun. - Tampilkan rumusan
masalah dalam satu kalimat pendek berdasarkan makalah. - Jika detail
lokal tidak memiliki angka kuantitatif di makalah, jangan menciptakan
angka baru.

------------------------------------------------------------------------

### SLIDE 8 --- BAB III: USULAN GLUCAST DAN DAMPAK YANG DIHARAPKAN

**Headline:** `Prediksi → penjelasan → peringatan yang lebih informatif`

Poin utama: - **LSTM:** memproyeksikan kadar glukosa dari data
temporal. - **SHAP:** menjelaskan kontribusi fitur terhadap prediksi. -
**Dashboard:** menampilkan triase Normal, Waspada, dan Kritis. -
**Target prediksi:** 30 menit ke depan. - **Dampak yang diharapkan:**
mendukung pemantauan proaktif dan pengambilan keputusan yang lebih
informatif.

Detail teknis yang boleh ditampilkan bila relevan dengan isi makalah: -
Riwayat input: 4 jam / 48 timesteps. - Horizon prediksi: 30 menit / 6
timesteps. - Preprocessing: interpolasi linier, normalisasi Min-Max,
sliding window. - Dataset: OhioT1DM. - RMSE gabungan yang dilaporkan:
20,66 mg/dL. - Fitur yang disebutkan: glukosa, laju basal, denyut
jantung, dosis bolus, langkah, karbohidrat.

Visual: - Pipeline ringkas
`Data → Preprocessing → LSTM → SHAP → Dashboard`. - Mockup dashboard
diberi label `Ilustrasi rancangan/purwarupa` bila bukan tangkapan layar
sistem nyata. - Gunakan angka teknis sebagai bukti pendukung, bukan
klaim bahwa sistem telah tervalidasi klinis. - Jangan menambahkan nilai
SHAP atau metrik lain yang tidak tercantum.

------------------------------------------------------------------------

### SLIDE 9 --- KESIMPULAN DAN Q&A

**Headline:**
`Research gap yang jelas menghasilkan arah solusi yang lebih terukur`

Poin: - **BAB I:** literatur memetakan metode, temuan, dan
keterbatasan. - **BAB II:** analisis menstrukturkan gejala, masalah
inti, penyebab, dan dampak. - **BAB III:** tiga research gap mengarahkan
perumusan masalah dan usulan GLUCAST. - Penutup: `Terima kasih · Q&A`.

Visual: - Kembali ke motif kurva glukosa dari cover. - Tiga tahap
`Literatur → Analisis → Perumusan`. - Satu kalimat penutup; hindari
paragraf kesimpulan. - Referensi tambahan dapat dibuat sebagai slide
opsional jika diwajibkan dosen.

------------------------------------------------------------------------

## 7. Animation & Interaction

Gunakan animasi sederhana untuk membantu urutan berpikir, bukan sebagai
hiburan utama.

-   Transisi Fade konsisten.
-   Slide 2--3: tema literatur dan sintesis muncul bertahap.
-   Slide 4--5: gejala → masalah inti → penyebab → dampak.
-   Slide 6--7: tiga gap dan transformasi masalah muncul berurutan.
-   Slide 8: pipeline data sampai dashboard bergerak dari kiri ke kanan
    jika didukung.
-   Seluruh slide tetap dapat dipahami tanpa animasi.
-   Jangan memakai suara, blinking, spinning, bouncing, atau transisi
    berlebihan.
-   Jangan menyebut tombol interaktif jika tidak memiliki fungsi nyata.

------------------------------------------------------------------------

## 8. Scientific Integrity & Source Fidelity

Wajib: 1. Baca makalah lengkap, termasuk BAB I--III, literature matrix,
diagram pohon masalah, dan daftar pustaka. 2. Pertahankan nama dan
urutan bab persis seperti makalah. 3. Pertahankan jumlah literatur: 10
artikel, rentang 2022--2026. 4. Pertahankan detail teknis hanya jika
sesuai dengan sumber. 5. Bedakan temuan eksplorasi dataset dari
generalisasi seluruh populasi. 6. Bedakan metrik evaluasi model dari
validasi klinis. 7. Bedakan solusi yang diusulkan dari dampak yang
diharapkan. 8. Cantumkan sitasi ringkas pada slide yang menggunakan data
atau klaim literatur. 9. Jangan membuat sitasi, referensi, hasil
eksperimen, nilai SHAP, atau data kasus baru. 10. Jika ada
ketidaksesuaian angka atau detail di makalah, tandai `PERLU VERIFIKASI`;
jangan memperbaikinya diam-diam.

------------------------------------------------------------------------

## 9. Presenter Notes

Jika tooling mendukung speaker notes: - Tambahkan 2--4 kalimat
penjelasan per slide. - Gunakan notes untuk definisi dan detail yang
terlalu panjang untuk slide. - Jelaskan metodologi studi literatur dan
hasil sintesis secara lisan. - Jelaskan hubungan antara pohon masalah
dan research gap. - Jangan menaruh seluruh paragraf makalah pada slide
utama.

------------------------------------------------------------------------

## 10. Quality Control

Sebelum menyelesaikan file: - Tepat 9 slide utama, kecuali ada instruksi
jumlah berbeda dari dosen. - Ketiga bab makalah terwakili secara
eksplisit dan berurutan. - BAB I benar-benar membahas studi literatur. -
BAB II benar-benar membahas analisis masalah. - BAB III benar-benar
membahas perumusan masalah penelitian. - Semua angka, istilah, nama,
NIM, dosen, dan sitasi sesuai PDF. - Tidak ada teks terpotong, font
terlalu kecil, grafik tanpa label, atau objek bertabrakan. - Grafik dan
diagram mudah dipahami dari layar proyektor. - Render seluruh slide
untuk inspeksi visual bila tooling mendukung. - File PowerPoint dapat
dibuka dan diedit.

------------------------------------------------------------------------

## 11. Deliverables

-   `PPT_GLUCAST_RTI_2026.pptx`
-   File sumber pembuat PPTX jika tersedia.
-   PDF preview opsional.
-   Catatan singkat untuk angka/isi yang perlu diverifikasi, jika
    ditemukan.

**Instruksi akhir:** Baca `C_GLUCAST_MakalahUTS.pdf` terlebih dahulu,
lalu buat presentasi ringkas yang mengikuti tiga bab makalah secara
eksplisit. Jangan berhenti pada outline. Hasil akhir harus berupa PPTX
yang rapi, editable, akademik, visual, dan akurat terhadap sumber.
