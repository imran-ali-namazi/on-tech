# Chess: A WinForms Chess Application

This project is a complete two-colour, local WinForms chess application. It constructs the board, models pieces and squares, calculates legal-looking move options, handles drag-and-drop movement, records captured pieces, supports two view orientations, and provides same-screen, dual-window, and remote-mode presentation states.

The implementation is intentionally compact. It is stronger than a visual chessboard demonstration, but it is not a full chess rules engine: there is no check or checkmate search, pawn promotion, en passant, move history, or chess clock.

---

## 1. Application Entry and Window Structure

`Program.Main` enables Windows visual styles and starts `ChessGame`:

```vb
<STAThread>
Public Shared Sub Main()
    Application.EnableVisualStyles()
    Application.SetCompatibleTextRenderingDefault(False)
    Application.Run(New ChessGame())
End Sub
```

The STA thread attribute is required for Windows Forms and visual drag-and-drop behaviour.

`ChessGame` is the main form. It contains three major areas:

- A **captured-piece panel** split vertically into opponent captures and player captures.
- A **board area** containing the main board and optional second board.
- A **mode toolbar** for same-screen, dual-screen, remote, and About actions.

The constructor begins by creating the designer controls and attaching the About menu:

```vb
Public Sub New(Optional mode As UIScreen = Nothing)
    InitializeComponent()
    AddHandler AboutMnu.Click, AddressOf AboutMnu_Click

    All.SplitterDistance = Square.Size + 16
    Boards.Panel1.AutoScroll = True
    Boards.Panel1.AutoScrollMinSize = Board.Size
    Boards.Panel2.AutoScroll = True
    Boards.Panel2.AutoScrollMinSize = OppBoard.Size

    Screen = If(mode, New UIScreen(Me, UIScreen.UIState.Dual_Screens, True))
End Sub
```

The screen parameter is also used when the application creates a separate window for Black. It is not merely presentation data: the UIScreen object determines board orientation and which pieces may be moved.

---

## 2. Board, Pieces, Squares, and Colours

The engine uses four pieces of domain state:

| Concept | C# type | Responsibility |
|---|---|---|
| Board | `Board` | Creates pieces and squares, enforces turns, performs moves |
| Square | `Square` | Stores screen location and occupant piece ID |
| Piece | `Piece` | Displays and drags the piece image |
| PieceId | `PieceId` | Identifies colour, type, and numbered piece |

Each piece is identified with a value struct:

```vb
Public Structure PieceId
    Public ReadOnly Black As Boolean
    Public ReadOnly Who As Who
    Public ReadOnly Index As Integer
End Structure
```

For example, `new PieceId(false, Who.Pawn, 3)` means **White Pawn 3**. `Index` distinguishes two rooks, knights, bishops, and eight pawns while the king and queen use index zero.

A square stores a nullable `PieceId`:

```vb
Public Property Piece As PieceId?
```

This is an occupancy lookup that avoids searching the complete piece list for every move. It also lets `MoveResolver` distinguish an empty square from a square occupied by an enemy or ally.

The board uses algebraic coordinate values internally, with `X` from 1 to 8 and `Y` from 1 to 8. The naming convention is visible in the square label: X 1 is `A`, X 2 is `B`, and so on.

---

## 3. Starting Position and Board Initialisation

The static `Board` constructor defines every starting position before a board instance is created.

The pawns are placed on rows 2 and 7:

```vb
For i As Integer = 1 To 8
    pieces.Add(New PieceId(False, Who.Pawn, i), New Point(i, 2))
    pieces.Add(New PieceId(True, Who.Pawn, i), New Point(i, 7))
Next
```

The remaining setup is explicit:

```vb
' White pieces on row 1
' Black pieces on row 8
pieces.Add(New PieceId(False, Who.Rook, 1), New Point(1, 1))
pieces.Add(New PieceId(False, Who.Knight, 1), New Point(2, 1))
pieces.Add(New PieceId(False, Who.Bishop, 1), New Point(3, 1))
pieces.Add(New PieceId(False, Who.Queen, 0), New Point(4, 1))
pieces.Add(New PieceId(False, Who.King, 0), New Point(5, 1))
```

Each `Board` instance allocates an 9 by 9 `Square` array, although indexes 1 through 8 are used. This extra boundary makes array handling marginally simpler.

The constructor creates one square for every visible board coordinate and one `Piece` for every entry in the static dictionary:

```vb
For x As Integer = 1 To 8
    For y As Integer = 1 To 8
        AllSquares(x, y) = New Square(board, x, y, inverted)
    Next
Next

For Each item In pieces
    Dim piece As New Piece(board, item.Key, inverted) With {
        .Square = AllSquares(item.Value.X, item.Value.Y)
    }
    AllPieces.Add(piece)
Next
```

The `inverted` flag is crucial. It changes screen position without changing chess coordinates. Thus black and white views can share the same `Square.X` and `Square.Y` values while appearing from opposite sides.

---

## 4. Coordinate Conversion and Board Orientation

The 50-pixel square size creates an 400-pixel board. `Square` also has 10-pixel padding inside and around the label layout.

Coordinate conversion is isolated in `xt`:

```vb
Public Shared Function ResolveX(x As Integer, inverted As Boolean) As Integer
    Return If(inverted, 8 - x, x - 1) * Square.Size
End Function

Public Shared Function ResolveY(y As Integer, inverted As Boolean) As Integer
    Return If(inverted, y - 1, 8 - y) * Square.Size
End Function
```

For the standard host view:

- Internal X = 1 starts at screen X = 0.
- Internal X = 8 starts at screen X = 350.
- Internal Y = 1 starts at screen Y = 350.
- Internal Y = 8 starts at screen Y = 0.

For an inverted view:

- X is reversed.
- Y is reversed.

The piece and square both receive the same `inverted` value. During mouse release, the piece translates the drop using `xt.ResolveX` and `xt.ResolveY`, so it checks the landing position against the actual visible orientation.

---

## 5. Piece Dragging and Move Preview

Every piece is a `PictureBox` that loads a GIF into the same 46-pixel-class content area. The constructor loads an image by colour and piece type:

```vb
ui.Load(fol & If(id.Black, "b", "w") & id.Who.ToString() & "46.gif")
```

Mouse-down begins the interaction:

```vb
Dim ev As New PieceEventArgs()
BeforeMove(Me, ev)
If Not ev.Movable Then
    Return
End If
```

`BeforeMove` is an opportunity for the board to populate `ev.Options` with legal destinations. If the list is empty, `Movable` is false and the piece does not begin dragging.

When a valid drag begins:

1. The source square turns light green.
2. Every destination square turns light cyan.
3. The piece is brought to the front.
4. Mouse movement updates the picture box location.
5. Mouse-up scans every option for the first square that contains the pointer.

The drop test uses the piece's top-left location and the 50-pixel square size:

```vb
Dim x As Integer = xt.ResolveX(item.X, inverted)
Dim y As Integer = xt.ResolveY(item.Y, inverted)

If ui.Left > x AndAlso ui.Left - x < Square.Size - Square.Padding AndAlso
   ui.Top > y AndAlso ui.Top - y < Square.Size - Square.Padding Then
    Move(Me, New PieceEventArgs(item))
End If
```

If no option contains the drop point, `Square = Square` resets the piece location to its original square.

---

## 6. Turn Control and Dual-Screen Synchronisation

The board has a private `blacksTurn` flag. Before move resolution, `piece_BeforeMove` verifies that it is the correct side:

```vb
If piece.Id.Black <> blacksTurn OrElse
   (otherBoard IsNot Nothing AndAlso blacksTurn <> inverted) Then
    Return
End If
```

In a same-screen game, `blacksTurn` alternates after every normal move.

In dual-screen mode, `inverted` distinguishes the host and second board. The host screen is adjusted to White orientation and the Black window uses an inverted board. The second board is also connected to the first:

```vb
Board.SetOtherBoard(InvertedBoard)
InvertedBoard.SetOtherBoard(Board)
```

When a piece moves, the board that originated the move publishes `PieceMove`:

```vb
If originatesHere AndAlso PieceMove IsNot Nothing Then
    PieceMove(sender, e)
End If
```

The other board subscribes to the same event and receives the same destination-square event. It changes the corresponding internal piece position, so the two views stay synchronised.

In a same-screen setup, `blacksTurn` plus inverted board orientation prevents a different player from moving the wrong side.

---

## 7. MoveResolver: Piece-Specific Rules

`MoveResolver.Resolve` is the central move-generation method. It adds destination squares to `PieceEventArgs.Options`.

### Pawns

Pawns move toward positive Y for White and negative Y for Black:

```vb
Dim dirn As Integer = If(p.Id.Black = False, 1, -1)
```

The resolver adds:

- Forward-left and forward-right capture squares.
- One forward square if it is empty.
- A two-square opening move only from row 2 for White or row 7 for Black.

The second argument pattern in `TryAddSquare` separates capture and forward movement:

```vb
TryAddSquare(s, -1, dirn, p.Id, False, True)
TryAddSquare(s, 1, dirn, p.Id, False, True)
TryAddSquare(s, 0, dirn, p.Id, True, False)
```

Sideways pawn moves require an opponent and reject empty or friendly squares. Forward moves reject occupied squares of either colour.

### Rooks and Sliding Pieces

Rooks call `CheckSides(False)`, which scans left, right, up, and down. Queens scan orthogonal directions and diagonals. Bishops call `CheckSides(True)`, adding diagonal destinations.

The scan stops in the following situations:

1. The board edge is reached.
2. A friendly piece blocks the ray.
3. An enemy piece is added and the ray stops.

`TryAddSquare` returns whether the scan may continue. King and knight movement therefore differs from long-range scanning.

### Knights

The knight loop tries two one/two squares in every combination:

```vb
TryAddSquare(s, x * 2, y, p.Id, False, False)
TryAddSquare(s, x, y * 2, p.Id, False, False)
```

The helper rejects board boundaries, friendly pieces, and naturally does not require an empty path, because knights jump.

### Kings

Kings use both orthogonal and diagonal `CheckSides` scans. The king scan adds at most one square in each direction because `CheckSides` breaks immediately after the first destination.

---

## 8. Captures and Committing a Move

Before updating the source position, `Board.piece_Move` examines whether the destination contains a piece:

```vb
If e.NewSquarePiece.HasValue Then
    xt.Item(AllPieces, e.NewSquarePiece.Value).Kill(board, killed, oppKilled)
End If
```

`Kill` removes the captured `PictureBox` from the board and returns it to the appropriate captured-piece panel.

The board then updates the moving piece:

```vb
moved.Add(p.Id)
p.Square.Piece = Nothing
p.Square = AllSquares(e.NewSquare.X, e.NewSquare.Y)
```

Setting `Piece.Square` updates both the piece's screen location and the destination's occupant ID.

Normal moves toggle `blacksTurn`. Castling is a special case: it moves the king and then moves the rook without toggling the turn a second time.

---

## 9. Castling Implementation

The resolver starts by rejecting castling if the king was previously moved:

```vb
If moved.Contains(p.Id) Then
    Return
End If
```

It also checks whether all squares between the king and rook are empty and whether a suitable rook is on the edge. Kingside and queenside destinations are treated as two-column jumps:

```vb
If lesser AndAlso lesserRook.Piece.HasValue AndAlso
   lesserRook.Piece.Value.Who = Who.Rook AndAlso
   Not moved.Contains(lesserRook.Piece.Value) Then
    o.Add(squares(p.Square.X - 2, p.Square.Y))
End If
```

On commit, `Board` identifies the move as castling when an unchanged king moves more than one column:

```vb
Dim castling As Boolean =
    p.Id.Who = Who.King AndAlso
    Math.Abs(e.NewSquare.X - p.Square.X) > 1
```

It then finds the rook at column 8 or 1 and moves it to the square beside the king. This implementation checks king movement and rook movement history, but it does not check that squares are unattacked or that the king is not currently in check.

---

## 10. UI Modes, State Changes, and Reset Limitations

`UIScreen` defines three presentation states:

```vb
Public Enum UIState
    Same_Screen
    Dual_Screens
    Remote
End Enum
```

The same-screen state keeps only one board visible. Dual-screen mode creates a second `ChessGame` for the opposite side. Remote mode reserves the toolbar fields for local and remote IP values, though no network transport is implemented in the shown files.

Mode changes are routed through `WinHelper.CycleStates`. It associates enum values with menu items and cycles to the next mode when the split button is pressed.

The toolbar's initial state is applied in `OnShown`:

```vb
If Screen.State = UIScreen.UIState.Dual_Screens AndAlso Not Screen.IsHost Then
    UIModeMnu.Visible = False
Else
    WinHelper.CycleStates(Of UIScreen.UIState)(UIModeMnu,
        AddressOf UIModeMnu_StateChanged)
End If

SetGameState()
```

`SetGameState` creates boards if needed, sets the window title, and optionally shows or hides the second board.

### Important implementation limits

- The game does not detect check, checkmate, or stalemate.
- Pawns do not promote when they reach the final rank.
- En passant is not implemented.
- Castling does not verify attacked squares.
- Captured piece lists are visual only.
- There is no move history or undo operation.
- Remote mode stores IP text but does not perform network moves.

Together, the mode and board systems demonstrate the separation of chess coordinates, WinForms controls, piece identity, turn state, and UI presentation. The resulting architecture is easy to extend by replacing or supplementing `MoveResolver` and adding full-game-state validation.