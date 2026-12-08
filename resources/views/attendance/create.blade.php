<!-- resources/views/data/create.blade.php -->

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NOT FOUND</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&family=Lobster&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Roboto', sans-serif;
            background-color: #f4f4f4;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }

        .container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 400px;
            box-sizing: border-box;
        }

        h1 {
            font-family: 'Lobster', cursive;
            text-align: center;
            margin-bottom: 20px;
            color: #28a745;
            /* Warna hijau yang menarik */
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: 700;
            color: #333;
        }

        input,
        select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 16px;
            /* Ukuran font lebih besar */
        }

        button {
            width: 100%;
            padding: 10px;
            background-color: #28a745;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 700;
            /* Menggunakan huruf tebal untuk tombol */
        }

        button:hover {
            background-color: #218838;
        }

        .success-message {
            color: green;
            text-align: center;
            margin-bottom: 15px;
            font-weight: 700;
            /* Huruf tebal untuk pesan sukses */
        }
    </style>
</head>

<body>
    <div class="container">
        @if(session('success'))
        <div class="success-message">
            {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div class="error-message" style="color: red; text-align: center; margin-bottom: 15px;">
            {{ session('error') }}
        </div>
        @endif

        <form action="{{ route('attendance.store') }}" method="POST">
            @csrf
            <div class="form-group">
                <label for="kode">Kode:</label>
                <input type="text" id="kode" name="kode" required>
            </div>
            <div class="form-group">
                <label for="id">ID:</label>
                <input type="number" id="id" name="id" value="{{ old('id') }}" required>
            </div>
            <div class="form-group">
                <label for="tanggal">Tanggal:</label>
                <input type="date" id="tanggal" name="tanggal" value="{{ old('tanggal', now('Asia/Jakarta')->format('Y-m-d')) }}" required>
            </div>
            <div class="form-group">
                <label for="jam">Jam:</label>
                <input type="time" id="jam" name="jam" value="{{ old('jam') }}" required>
            </div>
            <button type="submit">Simpan</button>
        </form>
    </div>
</body>

</html>