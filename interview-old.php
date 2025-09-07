<?php
// interview.php
// This can be included in both Applicant and Interviewer portals.
// You may use query params like ?role=applicant or ?role=interviewer

$role = $_GET['role'] ?? 'applicant'; // default is applicant
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Interview Room - <?= ucfirst($role) ?></title>
  <style>
    body { font-family: Arial, sans-serif; background: #f4f4f9; text-align: center; padding: 20px; }
    video { width: 45%; border: 2px solid #6c3ad7; border-radius: 10px; margin: 10px; }
    button { padding: 10px 15px; margin: 10px; border: none; border-radius: 5px;
             background: #6c3ad7; color: white; cursor: pointer; }
    button:hover { background: #5a2fc2; }

    #transcriptBox {
      margin-left:5%;
      width: 90%;
      border: 1px solid #ccc;
      background: #fff;
      padding: 10px;
      margin-top: 20px;
      height: 150px;
      overflow-y: auto;
      font-size: 14px;
      border-radius: 6px;
    }
  </style>
</head>
<body>
  <h2>VoIP Interview (<?= ucfirst($role) ?>)</h2>
  <div id="videos">
    <video id="localVideo" autoplay muted playsinline></video>
    <video id="remoteVideo" autoplay playsinline></video>
  </div>
  <?php if ($role === 'applicant'): ?>
    <button id="startCall">Start Interview</button>
  <?php else: ?>
    <p>Waiting for applicant to start interview...</p>
  <?php endif; ?>
  <button id="hangup">Hang Up</button>

  <h3>Live Transcription</h3>
  <div id="transcriptBox">Waiting for speech...</div>

  <script>
    let localStream, peerConnection, ws;
    const localVideo = document.getElementById("localVideo");
    const remoteVideo = document.getElementById("remoteVideo");

    const role = "<?= $role ?>";
    const signalingServer = "ws://localhost:8080"; // PHP Ratchet server
    const config = { iceServers: [{ urls: "stun:stun.l.google.com:19302" }] };

    ws = new WebSocket(signalingServer);

    ws.onmessage = async (msg) => {
      const data = JSON.parse(msg.data);

      switch (data.type) {
        case "offer":
          if (role === "interviewer") await handleOffer(data.offer);
          break;
        case "answer":
          if (role === "applicant") await handleAnswer(data.answer);
          break;
        case "candidate":
          await handleCandidate(data.candidate);
          break;
      }
    };

    async function initPeer() {
      peerConnection = new RTCPeerConnection(config);

      peerConnection.ontrack = (event) => {
        remoteVideo.srcObject = event.streams[0];
      };

      peerConnection.onicecandidate = (event) => {
        if (event.candidate) {
          ws.send(JSON.stringify({ type: "candidate", candidate: event.candidate }));
        }
      };

      localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
      localVideo.srcObject = localStream;
      localStream.getTracks().forEach(track => peerConnection.addTrack(track, localStream));
    }

    async function startCall() {
      await initPeer();
      const offer = await peerConnection.createOffer();
      await peerConnection.setLocalDescription(offer);
      ws.send(JSON.stringify({ type: "offer", offer }));
    }

    async function handleOffer(offer) {
      await initPeer();
      await peerConnection.setRemoteDescription(new RTCSessionDescription(offer));
      const answer = await peerConnection.createAnswer();
      await peerConnection.setLocalDescription(answer);
      ws.send(JSON.stringify({ type: "answer", answer }));
    }

    async function handleAnswer(answer) {
      await peerConnection.setRemoteDescription(new RTCSessionDescription(answer));
    }

    async function handleCandidate(candidate) {
      try {
        await peerConnection.addIceCandidate(new RTCIceCandidate(candidate));
      } catch (e) {
        console.error("Error adding ICE candidate", e);
      }
    }

    document.getElementById("hangup").onclick = () => {
      peerConnection.close();
      ws.close();
      console.log("Call ended.");
    };

    <?php if ($role === 'applicant'): ?>
    document.getElementById("startCall").onclick = startCall;
    <?php endif; ?>







    // ==== Speech-to-Text ====
let transcriptBox = document.getElementById("transcriptBox");
let recognition;
if ('webkitSpeechRecognition' in window) {
  recognition = new webkitSpeechRecognition();
  recognition.continuous = true;
  recognition.interimResults = true;
  recognition.lang = "en-US";

  recognition.onresult = (event) => {
    let transcript = "";
    for (let i = event.resultIndex; i < event.results.length; ++i) {
      transcript += event.results[i][0].transcript;
    }
    transcriptBox.innerHTML =`<b>${role} : </b> ${transcript}`;


    // Send transcript to PHP backend for saving
    fetch("save_transcript.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        role: role,
        interviewId: interviewId,
        transcript: transcript
      })
    });
  };

  recognition.onerror = (event) => {
    console.error("Speech recognition error:", event.error);
  };

  recognition.start();
} else {
  transcriptBox.innerText = "Speech Recognition not supported in this browser. Use Chrome/Edge.";
}
  </script>
</body>
</html>
