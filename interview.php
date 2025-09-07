<?php
session_start();

// Determine role from query (applicant / interviewer)
$role = isset($_GET['role']) ? $_GET['role'] : 'guest';
// Optional: applicant/interview session id
$interviewId = isset($_GET['id']) ? $_GET['id'] : uniqid('interview_');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Interview Room - <?php echo ucfirst($role); ?></title>
  <style>
    body {
      font-family: Arial, sans-serif;
      background: #f5f5f5;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: flex-start;
      padding: 20px;
    }
    h2 { color: #333; }
    video {
      width: 45%;
      margin: 10px;
      border: 3px solid #666;
      border-radius: 8px;
    }
    #videos {
      display: flex;
      justify-content: center;
      flex-wrap: wrap;
    }
    #transcriptBox {
      width: 90%;
      max-width: 800px;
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
  <h2>Interview Room (<?php echo ucfirst($role); ?>)</h2>

  <div id="videos">
    <video id="localVideo" autoplay playsinline muted></video>
    <video id="remoteVideo" autoplay playsinline></video>
  </div>

  <h3>Live Transcription</h3>
  <div id="transcriptBox">Waiting for speech...</div>

<script>
const role = "<?php echo $role; ?>";
const interviewId = "<?php echo $interviewId; ?>";
const signalingServer = "ws://localhost:8080"; // Your Ratchet server

let pc = new RTCPeerConnection();
let ws = new WebSocket(signalingServer);

// Handle local media
navigator.mediaDevices.getUserMedia({ video: true, audio: true })
  .then(stream => {
    document.getElementById("localVideo").srcObject = stream;
    stream.getTracks().forEach(track => pc.addTrack(track, stream));
  });

// Handle remote stream
pc.ontrack = event => {
  document.getElementById("remoteVideo").srcObject = event.streams[0];
};

// Send ICE candidates
pc.onicecandidate = event => {
  if (event.candidate) {
    ws.send(JSON.stringify({
      type: "candidate",
      candidate: event.candidate,
      role: role,
      room: interviewId
    }));
  }
};

// WebSocket signaling
ws.onopen = () => {
  console.log("Connected to signaling server as " + role);
  if (role === "applicant") {
    pc.createOffer().then(offer => {
      pc.setLocalDescription(offer);
      ws.send(JSON.stringify({ type: "offer", offer: offer, room: interviewId }));
    });
  }
};

ws.onmessage = event => {
  let data = JSON.parse(event.data);

  if (data.room !== interviewId) return; // filter by room

  if (data.type === "offer" && role === "interviewer") {
    pc.setRemoteDescription(new RTCSessionDescription(data.offer));
    pc.createAnswer().then(answer => {
      pc.setLocalDescription(answer);
      ws.send(JSON.stringify({ type: "answer", answer: answer, room: interviewId }));
    });
  } else if (data.type === "answer" && role === "applicant") {
    pc.setRemoteDescription(new RTCSessionDescription(data.answer));
  } else if (data.type === "candidate") {
    pc.addIceCandidate(new RTCIceCandidate(data.candidate));
  }
};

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
    transcriptBox.innerText = transcript;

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
