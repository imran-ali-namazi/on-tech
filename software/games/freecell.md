# FreeCell: Card-Stack Solitaire

This project implements a FreeCell-style solitaire game in WinForms. It creates a shuffled 52-card deck, deals the cards into eight lower columns, leaves four temporary holding cells and four foundation cells across the top, and lets the player drag one card or a valid descending card set.

The code is built around a `Card` model, a visual `CardView`, and a `Freecell` game coordinator. The model stores suit and face; the view manages mouse dragging and artwork; the coordinator owns column lists, cell lists, foundation lists, and all move validation.

---

## 1. Starting the Application and Creating a Game

`Program.Main` starts the WinForms application and creates `CardGame`:

```vb
<STAThread>
Public Shared Sub Main()
    Application.EnableVisualStyles()
    Application.SetCompatibleTextRenderingDefault(False)
    Application.Run(New CardGame())
End Sub
```

When `CardGame` loads, it automatically performs the New Game menu action:

```vb
Private Sub Solitaire_Load(sender As Object, e As EventArgs)
    newGameToolStripMenuItem.PerformClick()
End Sub
```

New Game clears the old controls and creates a fresh `Freecell`:

```vb
Private Sub newGameToolStripMenuItem_Click(
    sender As Object,
    e As EventArgs)

    PlayingRegion.Controls.Clear()
    new Freecell(PlayingRegion)
End Sub
```

The old `Freecell` object becomes unreachable after the controls are cleared. A new deck is therefore created and dealt every time.

---

## 2. The Card Model

Each card has a suit and a face:

```vb
Public Class Card
    Public Property Suit As Suit
    Public Property Face As Face
End Class
```

`Face` is an enum from Ace through King:

```vb
Public Enum Face
    Ace = 1
    Two = 2
    Three = 3
    Four = 4
    Five = 5
    Six = 6
    Seven = 7
    Eigth = 8
    Nine = 9
    Ten = 10
    Jack = 11
    Queen = 12
    King = 13
End Enum
```

The enum misspells Eight as `Eigth`. The displayed code and existing source rely on that name, so renaming it requires changing the enum and generated resources, not just the spelling.

`Suit` has four values:

```vb
Public Enum Suit
    Hearts
    Diamonds
    Clubs
    Spades
End Enum
```

The card pack is created with a nested loop:

```vb
For Each face In [Enum].GetValues(GetType(Face))
    For Each suit In [Enum].GetValues(GetType(Suit))
        cards.Add(New Card() With {
            .Face = CType(face, Face),
            .Suit = CType(suit, Suit)
        })
    Next
Next
```

This produces 13 faces multiplied by 4 suits, or 52 unique cards.

---

## 3. Card Resources and Falling Rules

Each card file is named like `spades-8-75.png`, `hearts-k-75.png`, or `diamonds-a-75.png`. `GetFileName` converts the face enum to a short resource name:

```vb
If card.Face = Face.Ace Then
    face = "a"
ElseIf card.Face = Face.Jack Then
    face = "j"
ElseIf card.Face = Face.Queen Then
    face = "q"
ElseIf card.Face = Face.King Then
    face = "k"
Else
    face = Convert.ToInt32(card.Face).ToString()
End If

Return String.Format("{1}-{0}-75.png",
                     face,
                     card.Suit.ToString().ToLower())
```

FreeCell column sequences must be descending and alternate by colour. `CanFallOn` implements exactly that:

```vb
Dim whatRed As Boolean =
    what.Suit = Suit.Diamonds OrElse what.Suit = Suit.Hearts
Dim onRed As Boolean =
    on.Suit = Suit.Diamonds OrElse on.Suit = Suit.Hearts

If onRed = whatRed Then
    Return False
End If

Return Convert.ToInt32(on.Face) - Convert.ToInt32(what.Face) = 1
```

For example, a red 9 can fall on a black 10, but a red 9 cannot fall on a red 10 and a 9 cannot fall on a King.

---

## 4. Deck Shuffling and Deal Layout

`Freecell` creates the model lists first:

```vb
For i As Integer = 0 To ColumnCount - 1
    cardsInPlay.Add(New List(Of CardView)())
Next

For i As Integer = 0 To 3
    finishedCards.Add(New List(Of CardView)())
Next
```

`cardsInPlay` is eight lists, one per lower column. `tempCards` is a four-slot array for the FreeCells. `finishedCards` is four suit-based foundation lists.

The deal removes a random card repeatedly:

```vb
While cards.Count > 0
    Dim c As Card = cards.GetRandomCard()
    Dim col As Integer = index Mod ColumnCount
    Dim row As Integer = index \ ColumnCount

    Dim cardView As New CardView(c, col, row)
    cardsInPlay(col).Add(cardView)
    playingRegion.Controls.Add(cardView)
    index += 1
End While
```

Index 0 goes to column 0, row 0. Index 7 goes to column 7, row 0. Index 8 goes to column 0, row 1. The sequence therefore deals clockwise across the eight columns.

With 52 cards, the first four columns receive 7 cards and the final four receive 6 cards. `cardView.BringToFront()` places later controls over earlier cards in the visual stack.

The random helper is simple but not cryptographically meaningful:

```vb
Dim c As Card = cards(
    Convert.ToInt32(New Random().NextDouble() * (cards.Count - 1)))
cards.Remove(c)
```

It creates a new `Random` for each removal. That is adequate for a casual game but can be replaced with one seeded `Random` instance for more conventional shuffling.

---

## 5. CardView and Screen Coordinates

`CardView` is a `75 by 107` bordered `UserControl`. The view loads an image for the card and stores its model object:

```vb
Public Sub New(card As Card, column As Integer, row As Integer)
    InitializeComponent()
    Card = card

    Dim file As String = card.GetFileName().
        Replace(".png", String.Empty).
        Replace("-", "_")

    BackgroundImage = CType(
        Resources.ResourceManager.GetObject(file),
        Bitmap)
    BackgroundImageLayout = ImageLayout.Stretch

    SetLocation(column, row)
End Sub
```

The card's model position is represented by `Column` and `Row`. `SetLocation` converts that position into screen pixels:

```vb
Public Sub SetLocation(column As Integer, row As Integer)
    Me.Column = column
    Me.Row = row
    label1.Text = String.Concat(column, ",", row)

    Dim negativeYOffset As Integer = If(row = -1, -70, 0)
    Location = New Point(
        column * ColumnWidth,
        120 + negativeYOffset + row * 50)
End Sub
```

The layout rules are:

- Column width is 90 pixels.
- Lower cards are spaced 50 pixels vertically.
- Normal cards at row `-1` are 70 pixels above the base 120-pixel position.
- Columns 0 through 3 are the temporary FreeCells.
- Columns 4 through 7 are the foundations.
- Lower tableau columns also use columns 0 through 7.

The two X ranges intentionally overlap: row `-1` places cards across the top, while row 0 or greater places them in the tableau.

---

## 6. Mouse Drag State in CardView

The view follows a mouse-down, mouse-move, and mouse-up state machine.

On mouse-down, `PreBeginMove` asks `Freecell` which cards may move:

```vb
Dim ev As New CardSetEventArgs()
PreBeginMove(Me, ev)

If ev.Valid Then
    cardSet = ev.CardSet
    For Each c In cardSet
        c.BeginMove()
    Next
End If
```

`BeginMove` records the pointer-to-card offset, changes the cursor, brings the card forward, and starts movement:

```vb
starting = Control.MousePosition.
    Subtract(FindForm().Location).
    Subtract(Me.Location)

Cursor = Cursors.SizeAll
BringToFront()
moving = True
```

While moving, the controller recalculates the nearest drop zone and moves every card in the set:

```vb
WhileMove(Me, New CardSetEventArgs() With {.CardSet = cardSet})
For Each c In cardSet
    c.MoveSet()
Next
```

`MoveSet` translates each card using the original pointer offset:

```vb
Me.Location = Control.MousePosition.
    Subtract(FindForm().Location).
    Subtract(starting)
```

On mouse-up, a valid move commits its new location. An invalid move restores each card's previous `Column` and `Row`:

```vb
Dim ev As New CardSetEventArgs() With {.CardSet = cardSet}
MoveComplete(Me, ev)

For Each c In cardSet
    If ev.Valid = False Then
        c.SetLocation(c.Column, c.Row)
    End If
    c.EndMove()
Next

cardSet = Nothing
```

During dragging, `OnPaint` overlays the card with translucent red, green, or highlight colour. Red means blocked; green means a valid target; highlight means the card is currently moving.

---

## 7. Pre-Move Validation

Before a drag begins, `cardView_PreBeginMove` determines the card set.

A card from a top FreeCell or foundation is a set of one:

```vb
If sender.Row = -1 Then
    set.Add(sender)
Else
    ' Search the tableau and add sender through the bottom card.
End If
```

A tableau card may be dragged with every card below it. The controller searches each lower column for `sender` and uses `GetRange`:

```vb
Dim index As Integer
If (index = col.IndexOf(sender)) <> -1 Then
    set.AddRange(col.GetRange(index, col.Count - index))
End If
```

For a multi-card set to be valid, every adjacent pair must be a legal descending, alternating-colour sequence:

```vb
For i As Integer = 0 To set.Count - 2
    If set(i + 1).Card.CanFallOn(set(i).Card) = False Then
        e.Valid = False
        Return
    End If
Next
```

This is the FreeCell tableau-sequence rule. The code does not implement an additional FreeCell capacity formula based on the number of empty cells, so it allows only the sequence itself rather than restricting a larger set to a specific maximum.

Double-clicking a tableau card does not begin a drag. Instead, it asks whether the card can be moved to a foundation.

---

## 8. Drop-Zone Calculation

During mouse movement, `cardView_WhileMove` determines whether the pointer is above or below the 120-pixel boundary:

```vb
Dim belowBar As Boolean = sender.Location.Y < 120
Dim nearestColumn As Integer =
    Math.Min(
        If(belowBar, 3, ColumnCount - 1),
        (sender.Location.X + CardView.ColumnWidth \ 2) \
        CardView.ColumnWidth)
```

Above the bar means one of the four top areas. Below the bar means the tableau.

The top branch:

- Allows one card only.
- Rejects dropping a FreeCell card back onto the same top column.
- Rejects an occupied top cell.

Pseudo-equivalent VB logic is:

```vb
e.Valid = e.CardSet.Count = 1 AndAlso
          Not (sender.Row = -1 AndAlso
               sender.Column = nearestColumn)

If e.Valid Then
    If tempCards(nearestColumn) IsNot Nothing Then
        e.Valid = False
    End If
End If
```

The tableau branch is similar but also validates the final card under the pointer:

```vb
target = cardsInPlay(dropColumn)(
    cardsInPlay(dropColumn).Count - 1)

dropOk = sender.Card.CanFallOn(target.Card)
target.TargetedErrorNotOk = Not dropOk
```

The nearest target square is highlighted green for a valid drop and red for an invalid one. `TargetedErrorNotOk` also clears the previous target before recalculating a new column.

---

## 9. Committing Moves and the Foundation

On a valid drop, `cardView_MoveComplete` removes the moved set from its old location:

```vb
If sender.Row <> -1 Then
    cardsInPlay(sender.Column).
        RemoveRange(sender.Row, e.CardSet.Count)
Else
    For i As Integer = 0 To 3
        If tempCards(i) Is sender Then
            tempCards(i) = Nothing
        End If
    Next
End If
```

For a top-cell drop:

```vb
tempCards(dropColumn) = sender
sender.SetLocation(dropColumn, -1)
```

For a tableau drop:

```vb
For Each item In e.CardSet
    cardsInPlay(dropColumn).Add(item)
    item.SetLocation(
        dropColumn,
        cardsInPlay(dropColumn).Count - 1)
Next
```

The foundation is handled specially by double-click:

```vb
Dim fin As List(Of CardView) =
    finishedCards(Convert.ToInt32(sender.Card.Suit))

If (fin.Count = 0 AndAlso sender.Card.Face = Face.Ace) OrElse
   (fin.Count > 0 AndAlso
    Convert.ToInt32(sender.Card.Face) =
    Convert.ToInt32(fin(fin.Count - 1).Card.Face) + 1) Then

    ' Remove sender from tableau or temporary cell
    fin.Add(sender)
    sender.SetLocation(
        4 + Convert.ToInt32(sender.Card.Suit),
        -1)
End If
```

Each suit uses its own foundation list. Only Ace may start a foundation, and subsequent cards must advance in exact ascending rank.

Double-clicks are restricted to the last card of a tableau column. Double-clicking a foundation card is rejected. A top FreeCell card may double-click to a foundation.

---

## 10. Known Limits and Extension Ideas

The implementation is a good demonstration of a card game state machine, but it has several limitations worth recognising.

### No Win Detection

The code never checks whether all 52 cards have reached four foundations. It does not display a win message or prevent further interaction after a completed game.

A VB.NET version could check:

```vb
Dim won As Boolean =
    finishedCards.All(
        Function(foundation) foundation.Count = 13)
```

### No Move Undo

There is no move history. A bad move can be reversed manually by dragging the card, but the application does not provide undo or redo.

### Limited Multi-Card Capacity

The code validates that a dragged tableau set is internally ordered, but it does not calculate the standard empty-FreeCell/empty-column formula that governs how many cards may be moved together.

### Imperfect Shuffling

`GetRandomCard` excludes the last card index as currently written and constructs a new `Random` for each removal. A better implementation would create one `Random` instance and use Fisher-Yates shuffling.

### Visual and Model Coordinates

Column and Row are stored by both the visual view and the controller lists. Drag invalidation restores them, but there is no central invariant-enforcing method. A cleaner design would move all position updates into `Freecell` and make `CardView` communicate intent only.

### Foundation Removal

The foundation double-click rule can move a card away from a tableau or FreeCell, but it does not provide a drag or double-click path to remove cards already moved onto a foundation. In this implementation, foundations are terminal.

Despite those limits, the core architecture is clear: suits and faces define cards, `CardView` is the drag interaction, and `Freecell` owns every game list and rule. The 120-pixel split between top holding areas and the lower tableau is the main coordinate boundary that makes the whole UI work.