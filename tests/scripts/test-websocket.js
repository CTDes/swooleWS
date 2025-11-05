const WebSocket = require('ws');

const ws = new WebSocket('ws://localhost:9501');

ws.on('open', () => {
    console.log('✅ Connected to WebSocket server');
    
    const token = process.argv[2] || 'test-token';
    const playerId = process.argv[3] || 'test-player-id';
    
    // CONNECT
    console.log('📤 Sending CONNECT...');
    ws.send(JSON.stringify({
        type: 'CONNECT',
        payload: {
            sessionToken: token,
            playerId: playerId
        }
    }));
});

ws.on('message', (data) => {
    const message = JSON.parse(data.toString());
    console.log('📨 Received:', JSON.stringify(message, null, 2));
    
    if (message.type === 'CONNECTED') {
        console.log('✅ Connected successfully!');
        
        // Enviar MOVE después de 1 segundo
        setTimeout(() => {
            console.log('📤 Sending MOVE...');
            ws.send(JSON.stringify({
                type: 'MOVE',
                payload: {
                    direction: 'up',
                    tileX: 10,
                    tileY: 11
                }
            }));
        }, 1000);
        
        // Enviar PING cada 30 segundos
        setInterval(() => {
            if (ws.readyState === WebSocket.OPEN) {
                console.log('📤 Sending PING...');
                ws.send(JSON.stringify({
                    type: 'PING',
                    payload: {}
                }));
            }
        }, 30000);
    }
    
    if (message.type === 'ERROR') {
        console.error('❌ Error:', message.payload);
    }
});

ws.on('error', (error) => {
    console.error('❌ WebSocket error:', error);
});

ws.on('close', () => {
    console.log('🔌 Disconnected from server');
});

// Manejar Ctrl+C
process.on('SIGINT', () => {
    console.log('\n👋 Closing connection...');
    ws.close();
    process.exit(0);
});

