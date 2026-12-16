import math
import time
import urllib.request
from pathlib import Path
import cv2
import mediapipe as mp
from mediapipe.tasks import python
from mediapipe.tasks.python import vision
import paho.mqtt.client as mqtt

STUDENT_ID = "69402040305"
TOPIC = f"iot_class/{STUDENT_ID}"
MODEL = Path(__file__).with_name("hand_landmarker.task")
URL = "https://storage.googleapis.com/mediapipe-models/hand_landmarker/hand_landmarker/float16/1/hand_landmarker.task"
THUMB_MARGIN = 0.35
STABLE_FRAMES = 4
NAMES = {4:"Thumb", 8:"Index", 12:"Middle", 16:"Ring", 20:"Pinky"}
EDGES = [(0,1),(0,5),(5,9),(9,13),(13,17),(17,0)]
EDGES += [(i,i+1) for tip in NAMES for i in range(tip-3,tip)]


def angle(a,b,c):
    x,y = a[0]-b[0], a[1]-b[1]
    u,v = c[0]-b[0], c[1]-b[1]
    return math.degrees(math.atan2(abs(x*v-y*u), x*u+y*v))


def raised(p):
    # Measure thumb extension along the pinky-to-index axis.
    dx,dy = p[5][0]-p[17][0], p[5][1]-p[17][1]
    width = math.hypot(dx,dy)
    palm = math.dist(p[0],p[9])
    if min(width,palm) < 1:
        return None
    outside = ((p[4][0]-p[5][0])*dx + (p[4][1]-p[5][1])*dy)/width
    scale = max(width,0.8*palm)
    up = []
    if (outside > THUMB_MARGIN*scale and angle(p[2],p[3],p[4]) > 150
            and math.dist(p[4],p[5]) > 0.5*scale):
        up.append(4)
    for tip in (8,12,16,20):
        base,pip,dip = p[tip-3:tip]
        if (angle(base,pip,dip) > 150 and angle(pip,dip,p[tip]) > 145
                and math.dist(p[tip],p[0]) > math.dist(pip,p[0])+0.18*palm):
            up.append(tip)
    return tuple(up)


def main():
    if not MODEL.exists():
        with urllib.request.urlopen(URL,timeout=60) as response:
            MODEL.write_bytes(response.read())
    options = vision.HandLandmarkerOptions(
        base_options=python.BaseOptions(model_asset_buffer=MODEL.read_bytes()),
        running_mode=vision.RunningMode.VIDEO, num_hands=1,
        min_hand_detection_confidence=0.6, min_tracking_confidence=0.6)
    client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION2)
    client.connect_async("broker.hivemq.com",1883,60)
    client.loop_start()
    cap = cv2.VideoCapture(0)
    previous = last_sent = None
    streak = timestamp = 0
    try:
        if not cap.isOpened():
            raise RuntimeError("Cannot open camera 0")
        with vision.HandLandmarker.create_from_options(options) as detector:
            while True:
                ok,img = cap.read()
                if not ok:
                    break
                img = cv2.flip(img,1)
                h,w = img.shape[:2]
                frame = mp.Image(image_format=mp.ImageFormat.SRGB,
                                 data=cv2.cvtColor(img,cv2.COLOR_BGR2RGB))
                timestamp = max(timestamp+1,time.monotonic_ns()//1000000)
                hands = detector.detect_for_video(frame,timestamp).hand_landmarks
                up = None
                if hands:
                    p = [(lm.x*w,lm.y*h) for lm in hands[0]]
                    up = raised(p)
                    pts = [(round(x),round(y)) for x,y in p]
                    for i,j in EDGES:
                        cv2.line(img,pts[i],pts[j],(220,180,60),2)
                    for i,pt in enumerate(pts):
                        active = i in (up or ())
                        cv2.circle(img,pt,8 if active else 4,
                                   (0,255,0) if active else (0,0,255),-1)
                streak = streak+1 if up == previous else 1
                previous = up
                label = "No hand"
                if up is not None:
                    label = "Checking..."
                    if streak >= STABLE_FRAMES:
                        count = len(up)
                        label = f"Fingers: {count}"
                        if count != last_sent and client.is_connected():
                            info = client.publish(TOPIC,str(count))
                            if info.rc == mqtt.MQTT_ERR_SUCCESS:
                                last_sent = count
                                print(f"{TOPIC}: {count}")
                status = "online" if client.is_connected() else "offline"
                lines = [f"ID: {STUDENT_ID}   MQTT: {status}",label,
                         " ".join(NAMES[i] for i in (up or ()))]
                for n,line in enumerate(lines):
                    for color,size in [((0,0,0),4),((80,255,170),2)]:
                        cv2.putText(img,line,(12,30+32*n),
                                    cv2.FONT_HERSHEY_SIMPLEX,0.65,color,size)
                cv2.imshow("Hand Detection MQTT",img)
                if (cv2.waitKey(1) & 255) in (27,ord("q")):
                    break
    finally:
        cap.release()
        cv2.destroyAllWindows()
        client.disconnect()
        client.loop_stop()


if __name__ == "__main__":
    main()

