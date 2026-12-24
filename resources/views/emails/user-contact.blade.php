<!doctype html>
<html lang="fr">
<body>
    <p>Bonjour,</p>
    <p>{{ $senderName }} vous a envoyé un message via LogeFacile.</p>
    <div style="white-space: pre-wrap">{{ $bodyText }}</div>
    @if ($senderEmail !== '')
        <p>Vous pouvez répondre directement à cet e-mail.</p>
    @endif
    <p>L’équipe LogeFacile</p>
</body>
</html>
