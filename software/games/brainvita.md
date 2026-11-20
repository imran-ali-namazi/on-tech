# Brainvita: Marble Jumping Game

**Brainvita** is a WinForms implementation of peg solitaire. The board is a cross of holes, marbles fill all but the centre hole, and the objective is to remove marbles by jumping over them.

<img src="%urlNode2%%nodeItem2%.jpg" class="img-fluid img-max-500" />

---

## 1. The Rules in One Move

A move has exactly three positions:

1. A marble in the **source** position.
2. Another marble in the **jumped** or **middle** position.
3. An empty hole in the **destination** position.

The source marble jumps in a horizontal or vertical straight line, over the middle marble, and lands in the empty destination. The move produces a new empty hole where the source was and removes the middle marble:<!--more-->

```text
Before:  [marble] [marble] [hole]
After:   [hole]   [hole]   [marble]
```

The jump is not valid if it is diagonal, if the source is not a marble, if the middle position is not a marble, or if the destination is already occupied. The game continues until no valid jump remains. A single remaining marble, ideally at the centre, is a perfect result.

---

## 2. The Cross-Shaped Board

The application stores the board conceptually as a 9 by 9 grid. Four 3 by 3 corner blocks are omitted, leaving the familiar cross shape:

```text
          1 2 3 4 5 6 7 8 9
Row 1             . . .
Row 2             . . .
Row 3             . . .
Row 4    . . . . . . . . .
Row 5    . . . . o . . . .
Row 6    . . . . . . . . .
Row 7             . . .
Row 8             . . .
Row 9             . . .
```

In the code, `x` means a column and `y` means a row. The corner omission is produced by this condition in `SetMarbles`:

```vb
If (x < 4 AndAlso y < 4) OrElse
   (x < 4 AndAlso y > 6) OrElse
   (x > 6 AndAlso y < 4) OrElse
   (x > 6 AndAlso y > 6) Then
    Continue For
End If
```

The remaining statements describe all valid board positions: two horizontal arms, two vertical arms, and the centre area. The board has 33 playable holes: 32 begin with marbles and 1 begins empty.

---

## 3. Application Startup

Windows starts at `Program.Main`. It enables visual styles, restores the standard text-rendering behaviour, and creates the `Main` form:

```vb
<STAThread>
Public Shared Sub Main()
    Application.EnableVisualStyles()
    Application.SetCompatibleTextRenderingDefault(False)
    Application.Run(New Main())
End Sub
```

The generated `Main` constructor calls `InitializeComponent()` first. That method creates the Reset button and configures the form. The constructor then performs game setup:

```vb
Public Sub New()
    InitializeComponent()
    Marble.SetMarbles(Me)
End Sub
```

This separation is typical of a WinForms application: the designer owns control creation and layout, while the class constructor owns application-level initialisation.

---

## 4. The Marble Object Model

Each board position is represented by one `Marble` object, even though the position may currently contain a hole. The object combines three concerns:

- **Coordinates:** `X` and `Y`
- **Dictionary key:** `Key = X * 10 + Y`
- **Visual state:** a `PictureBox` that displays marble, hole, or highlighted artwork

The state values are intentionally small integers:

| State | Meaning | Image |
| `0` | Empty hole | `hole.jpg` |
| `1` | Occupied by a marble | `marble.jpg` |
| `2` | Valid destination preview | `hilite.jpg` |

The VB.NET equivalent of `SetState` is:

```vb
Public Sub SetState(state As Integer)
    Me.State = state
    Select Case state
        Case 0
            pic.Image = Properties.Resources.hole
        Case 1
            pic.Image = Properties.Resources.marble
        Case Else
            pic.Image = Properties.Resources.hilite
    End Select
End Sub
```

The object uses state `2` only during a valid mouse drag. It is preview state, not a permanent marble state. During `MouseUp`, it becomes state `1`.

---

## 5. Coordinates and the Lookup Dictionary

Board objects are stored in a static dictionary:

```vb
Private Shared Marbles As Dictionary(Of Integer, Marble)
```

For a position at column `x` and row `y`, the key is `x * 10 + y`. Thus `(5, 5)` becomes `55`, `(4, 7)` becomes `47`, and `(9, 3)` becomes `93`.

The design is simple and collision-free for this 9 by 9 grid. Multiplication by 10 also makes the coordinate encoding easy to visualise while debugging.

Looking up a neighbour is handled by `Move`:

```vb
Private Function Move(x As Integer, y As Integer) As Marble
    Dim key As Integer = x * 10 + y
    If Marbles.ContainsKey(key) Then
        Return Marbles(key)
    End If
    Return Nothing
End Function
```

Returning `Nothing` distinguishes “outside the board or corner” from “valid board position.” The mouse logic checks the result before reading a neighbouring marble's state.

---

## 6. Board Creation and Reset

`SetMarbles` creates objects for valid coordinates and adds each object's `PictureBox` to the form. The picture boxes are placed on a 60-pixel grid:

```vb
Left = (x - 1) * Marble.MarbleSize + 10
Top = (y - 1) * Marble.MarbleSize + 10
Width = Marble.MarbleSize
Height = Marble.MarbleSize
```

The extra 10 pixels provide a small left/top margin. With `MarbleSize = 60`, consecutive cells begin 60 pixels apart.

After building the dictionary, setup empties the centre:

```vb
Marbles(55).SetState(0)
```

Reset has a similar purpose but reverses the state of every object:

```vb
Public Shared Sub Reset()
    For Each item In Marbles.Values
        item.SetState(1)
    Next
    Marbles(55).SetState(0)
End Sub
```

This restores the initial 32-marble arrangement instantly. It does not rebuild the board or reattach controls, because the existing objects are reusable.

The Reset button is a one-line bridge from the form to the model:

```vb
Private Sub btnReset_Click(sender As Object, e As EventArgs)
    Marble.Reset()
End Sub
```

---

## 7. Capturing a Drag: MouseDown

Each `PictureBox` subscribes to three mouse events:

```vb
AddHandler pic.MouseDown, AddressOf pic_MouseDown
AddHandler pic.MouseMove, AddressOf pic_MouseMove
AddHandler pic.MouseUp, AddressOf pic_MouseUp
```

MouseDown records the drag origin relative to the picture box:

```vb
Private At As Point?

Private Sub pic_MouseDown(sender As Object, e As MouseEventArgs)
    At = New Point(e.X, e.Y)
End Sub
```

`Point?` means the event has no active origin until a press occurs. It also lets the code clear the origin after a completed move.

The coordinates stored here are local mouse coordinates inside the 60 by 60 picture box. They are used only to decide whether the movement is predominantly horizontal or vertical.

---

## 8. Resolving a Move: MouseMove

MouseMove first checks whether a drag is active and whether a move was already found:

```vb
If Not At.HasValue OrElse CanJump Then
    Return
End If
```

The code then compares the current mouse position with the press position. A difference greater than 5 pixels is enough to determine a direction. It examines horizontal movement first and vertical movement second.

For a drag to the right:

```vb
Dim x As Integer = If(e.X > At.Value.X, 1, -1)
JumpOver = Move(X + x, Y)
JumpTo = Move(X + x + x, Y)
```

For a drag downward:

```vb
Dim y As Integer = If(e.Y > At.Value.Y, 1, -1)
JumpOver = Move(X, Y + y)
JumpTo = Move(X, Y + y + y)
```

The first destination is one cell away, while the second is exactly two cells away. This is why a mouse drag is called a “jump”: the middle square and the landing square are fixed from the direction of the drag.

---

## 9. Validating and Previewing a Jump

A move is valid only when every required position exists and its state is correct:

```vb
CanJump = JumpTo IsNot Nothing AndAlso
          JumpOver.State = 1 AndAlso
          JumpTo.State = 0
```

The middle must contain state `1`, a marble. The destination must contain state `0`, an empty hole. A missing `JumpTo` also prevents an out-of-board jump.

If valid, the code previews the move immediately:

```vb
If CanJump Then
    JumpOver.SetState(0)
    JumpTo.SetState(2)
End If
```

The middle marble becomes a hole. The destination changes to the highlighted image. The source marble remains visible while dragging, giving immediate visual feedback before MouseUp commits the move.

This preview is not itself final state. State `2` still requires MouseUp to turn the destination into a permanent marble.

---

## 10. Completing the Move, Resetting the Drag, and Known Caveats

MouseUp commits a valid preview:

```vb
Private Sub pic_MouseUp(sender As Object, e As MouseEventArgs)
    If Not CanJump Then
        Return
    End If

    SetState(0)
    JumpTo.SetState(1)
    JumpOver.SetState(0)

    At = Nothing
    JumpTo = Nothing
    JumpOver = Nothing
    CanJump = False
End Sub
```

The source is emptied, the destination receives a marble, and the jumped marble is emptied. The drag fields are cleared so one move cannot accidentally commit again.

The implementation is compact, but there are two important edge cases worth noting:

- **A hole can begin a drag:** `pic_MouseMove` never checks `Me.State = 1` before calculating a jump. Because of that, a hole might be used as a source and turn the landing hole into a marble. A complete implementation should begin by rejecting moves unless the source object is occupied.
- **The preview fields lock after a valid move:** `CanJump` prevents recalculation after a valid move is found. It is useful as a drag lock, although the code does not restore the preview if the mouse is redirected.

A stronger source check would be:

```vb
If Not At.HasValue OrElse CanJump OrElse State <> 1 Then
    Return
End If
```

The original code is a clean demonstration of WinForms state machines and coordinate lookup. The main design lessons are to keep board coordinates separate from screen pixels, represent all board positions as objects, use one state method for every visual change, and validate source, middle, and destination states before committing a move.