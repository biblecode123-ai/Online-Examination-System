<!DOCTYPE html>
<html>
<head>
    <title>Ofijan Structured PDF</title>
    <style>
        body { font-family: 'Helvetica', sans-serif; margin: 20px; color: #333; }
        .header { text-align: center; border-bottom: 2px solid #33B8E1; padding-bottom: 20px; margin-bottom: 30px; }
        .grid { display: flex; flex-wrap: wrap; justify-content: center; width: 100%; }
        .card { width: 45%; margin: 10px; border: 1px solid #ddd; padding: 10px; border-radius: 8px; page-break-inside: avoid; }
        .card img { max-width: 100%; height: auto; display: block; margin: 0 auto; }
        .card-number { font-size: 14px; font-weight: bold; color: #777; margin-top: 5px; text-align: left; }
        .footer { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 10px; color: #aaa; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Ofijan Generated Document</h1>
        <p>A multi-page structured layout.</p>
    </div>

    @foreach(array_chunk($images, 2) as $row)
        <div class="grid">
            @foreach($row as $index => $image)
                <div class="card">
                    <img src="{{ $image }}" alt="Image">
                    <div class="card-number"># {{ ($loop->parent->index * 2) + $loop->index + 1 }}</div>
                </div>
            @endforeach
        </div>
        @if(!$loop->last)
            <div style="page-break-after: always; padding-top: 50px;"></div>
        @endif
    @endforeach

    <div class="footer">
        Generated At: {{ $generated_at }} | Page of Ofijan Backend
    </div>
</body>
</html>
